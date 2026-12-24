<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\ClassSessionAttendee;
use App\Models\Language;
use App\Models\TeachingCategory;
use App\Models\TeachingOffer;
use App\Models\TeachingOfferApplication;
use App\Models\TeachingSubject;
use App\Models\User;
use App\Notifications\ClassSessionNotification;
use App\Notifications\TeachingOfferApplicationNotification;
use App\Services\ConversationService;
use App\Services\OpenSessionDiscoveryService;
use App\Services\SeoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OpenSessionController extends Controller
{
    public function __construct(
        private readonly OpenSessionDiscoveryService $discovery,
        private readonly SeoService $seo,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:12', Rule::exists('languages', 'code')->where('is_active', true)],
            'category' => ['nullable', 'string', 'max:120', Rule::exists('teaching_categories', 'slug')->where('is_active', true)],
            'subject' => ['nullable', 'string', 'max:120', Rule::exists('teaching_subjects', 'slug')->where('is_active', true)],
            'level' => ['nullable', 'string', Rule::in(TeachingOffer::LEVELS)],
            'mode' => ['nullable', 'string', Rule::in(TeachingOffer::MODES)],
            'date_range' => ['nullable', 'string', Rule::in(['today', 'week', 'month', 'all'])],
            'sort' => ['nullable', 'string', Rule::in(['soonest', 'highest_rated', 'newest_teacher'])],
        ]);

        $filters = [
            'search' => $filters['search'] ?? '',
            'language' => $filters['language'] ?? '',
            'category' => $filters['category'] ?? '',
            'subject' => $filters['subject'] ?? '',
            'level' => $filters['level'] ?? '',
            'mode' => $filters['mode'] ?? '',
            'date_range' => $filters['date_range'] ?? 'all',
            'sort' => $filters['sort'] ?? 'soonest',
        ];

        $sessions = $this->discovery->upcoming(array_filter($filters), $request->user(), 80);

        return Inertia::render('open-sessions/index', [
            'sessions' => $sessions,
            'filters' => $filters,
            'languages' => Language::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'native_name']),
            'categories' => TeachingCategory::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'color']),
            'subjects' => TeachingSubject::query()
                ->where('is_active', true)
                ->with('category:id,slug')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'teaching_category_id', 'name', 'slug'])
                ->map(fn (TeachingSubject $subject): array => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'slug' => $subject->slug,
                    'category_slug' => $subject->category?->slug,
                ]),
            'levels' => TeachingOffer::LEVELS,
            'modes' => TeachingOffer::MODES,
            'dateRanges' => ['today', 'week', 'month', 'all'],
            'sortOptions' => ['soonest', 'highest_rated', 'newest_teacher'],
            'startTeachingUrl' => $request->user()
                ? route('teacher.offers.index')
                : route('register'),
            'seo' => $this->seo->metadata([
                'title' => __('ui.seo.open_sessions.title'),
                'description' => __('ui.seo.open_sessions.description'),
                'canonicalUrl' => route('open-sessions.index'),
                'ogType' => 'website',
                'structuredData' => [
                    $this->seo->webPageSchema(
                        'CollectionPage',
                        __('ui.seo.open_sessions.title'),
                        __('ui.seo.open_sessions.description'),
                        route('open-sessions.index'),
                    ),
                    $this->itemListSchema($sessions),
                ],
            ]),
        ]);
    }

    public function join(Request $request, ClassSession $session, ConversationService $conversations): RedirectResponse
    {
        $this->ensureJoinable($session, $request->user());

        $enrolledCount = $session->attendees()
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->count();

        if ($enrolledCount >= $session->capacity) {
            if ($this->joinWaitingList($session, $request->user(), $conversations)) {
                return back()->with('status', __('ui.open_sessions.waitlisted'));
            }

            throw ValidationException::withMessages([
                'session' => __('ui.open_sessions.session_full'),
            ]);
        }

        DB::transaction(function () use ($conversations, $request, $session): void {
            $attendance = $session->attendees()
                ->where('user_id', $request->user()->id)
                ->first();

            if ($attendance?->status === ClassSessionAttendee::STATUS_ENROLLED) {
                throw ValidationException::withMessages([
                    'session' => __('ui.open_sessions.already_enrolled'),
                ]);
            }

            if ($attendance) {
                $attendance->forceFill([
                    'status' => ClassSessionAttendee::STATUS_ENROLLED,
                    'joined_at' => now(),
                    'cancelled_at' => null,
                    'no_show_at' => null,
                ])->save();
            } else {
                ClassSessionAttendee::create([
                    'class_session_id' => $session->id,
                    'user_id' => $request->user()->id,
                    'application_id' => null,
                    'status' => ClassSessionAttendee::STATUS_ENROLLED,
                    'joined_at' => now(),
                ]);
            }

            $session->load(['attendees.user', 'offer', 'teacher']);
            $conversation = $conversations->ensureSessionConversation($session);
            $conversations->addSystemMessage($conversation, __('ui.messages.system.session_student_added', [
                'student' => $request->user()->name,
                'session' => $session->title,
            ]));

            $request->user()->notify(new ClassSessionNotification(
                $session,
                ClassSessionNotification::EVENT_STUDENT_ADDED,
            ));

            $session->teacher->notify(new ClassSessionNotification(
                $session,
                ClassSessionNotification::EVENT_OPEN_SESSION_JOINED,
            ));
        });

        return back()->with('status', __('ui.open_sessions.joined'));
    }

    public function leave(Request $request, ClassSession $session, ConversationService $conversations): RedirectResponse
    {
        $session->load(['offer', 'teacher']);

        abort_unless($this->discovery->isPubliclyJoinable($session), 404);

        $attendance = $session->attendees()
            ->where('user_id', $request->user()->id)
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->firstOrFail();

        DB::transaction(function () use ($attendance, $conversations, $request, $session): void {
            $attendance->forceFill([
                'status' => ClassSessionAttendee::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            if ($attendance->application?->isCancellable()) {
                $attendance->application->forceFill([
                    'status' => TeachingOfferApplication::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                ])->save();
            }

            $session->load(['attendees.user', 'offer', 'teacher']);
            $conversation = $conversations->ensureSessionConversation($session);
            $conversations->addSystemMessage($conversation, __('ui.messages.system.session_student_cancelled', [
                'student' => $request->user()->name,
                'session' => $session->title,
            ]));

            $session->teacher->notify(new ClassSessionNotification(
                $session,
                ClassSessionNotification::EVENT_STUDENT_CANCELLED,
            ));
        });

        return back()->with('status', __('ui.open_sessions.left'));
    }

    private function ensureJoinable(ClassSession $session, User $user): void
    {
        $session->load(['offer', 'teacher.teacherProfile']);

        abort_unless($this->discovery->isPubliclyJoinable($session), 404);

        if ((int) $session->teacher_user_id === (int) $user->id) {
            throw ValidationException::withMessages([
                'session' => __('ui.open_sessions.own_session_error'),
            ]);
        }
    }

    private function joinWaitingList(ClassSession $session, User $user, ConversationService $conversations): bool
    {
        $session->loadMissing('offer.languages');

        if (! $session->offer?->allow_waiting_list || ! $session->offer->waitingListHasRoom()) {
            return false;
        }

        $existingActiveApplication = $session->offer->applications()
            ->where('student_user_id', $user->id)
            ->whereIn('status', TeachingOfferApplication::ACTIVE_STATUSES)
            ->exists();

        if ($existingActiveApplication) {
            throw ValidationException::withMessages([
                'session' => __('ui.open_sessions.already_waitlisted'),
            ]);
        }

        $application = TeachingOfferApplication::create([
            'teaching_offer_id' => $session->teaching_offer_id,
            'student_user_id' => $user->id,
            'teacher_user_id' => $session->teacher_user_id,
            'preferred_language_id' => $session->offer->languages->first()?->id,
            'preferred_starts_at' => $session->starts_at,
            'preferred_timezone' => $session->timezone,
            'status' => TeachingOfferApplication::STATUS_WAITLISTED,
            'message' => __('ui.open_sessions.waitlist_request_message', [
                'session' => $session->title,
            ], 'en'),
            'availability_note' => null,
            'requested_at' => now(),
        ]);

        $conversation = $conversations->ensureApplicationConversation($application);
        $conversations->addSystemMessage($conversation, __('ui.messages.system.application_submitted', [
            'student' => $user->name,
            'offer' => $session->offer->title,
        ]));

        $user->notify(new TeachingOfferApplicationNotification(
            $application,
            TeachingOfferApplicationNotification::EVENT_JOINED_WAITING_LIST,
        ));

        return true;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @return array<string, mixed>
     */
    private function itemListSchema(Collection $sessions): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => __('ui.seo.open_sessions.title'),
            'itemListElement' => $sessions->take(12)->values()->map(fn (array $session, int $index): array => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $session['title'],
                'url' => route('open-sessions.index').'#session-'.$session['id'],
            ])->all(),
        ];
    }
}
