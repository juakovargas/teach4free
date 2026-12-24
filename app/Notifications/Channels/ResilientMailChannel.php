<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * A mail server failure must not undo or block what the user was doing: the platform
 * notifications are also kept in the database, so the failure is only logged.
 *
 * Account mail (email verification, password reset) still fails visibly, because
 * there the message is the whole point of the action.
 */
class ResilientMailChannel extends MailChannel
{
    public function send($notifiable, Notification $notification)
    {
        try {
            return parent::send($notifiable, $notification);
        } catch (TransportExceptionInterface $exception) {
            if (! Str::startsWith($notification::class, 'App\\Notifications\\')) {
                throw $exception;
            }

            report($exception);

            return null;
        }
    }
}
