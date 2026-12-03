<?php

namespace ErnestDefoe\Armory\Listener;

use ErnestDefoe\Armory\BattlenetPassword;
use Flarum\User\Event\PasswordChanged;
use Flarum\User\Event\Saving;
use Flarum\User\RegistrationToken;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;

/**
 * A new account that arrives through Battle.net without a password of its own
 * goes on the "needs a password" list; any password change takes it off.
 */
class TrackBattlenetPassword
{
    public function __construct(protected BattlenetPassword $passwords)
    {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Saving::class, $this->saving(...));
        $events->listen(PasswordChanged::class, fn (PasswordChanged $event) => $this->passwords->clear((int) $event->user->id));
    }

    public function saving(Saving $event): void
    {
        $user = $event->user;
        if ($user->exists || Arr::get($event->data, 'attributes.password')) {
            return;
        }
        $tokenId = Arr::get($event->data, 'attributes.token');
        if (! is_string($tokenId) || $tokenId === '') {
            return;
        }
        if (RegistrationToken::query()->find($tokenId)?->provider !== 'battlenet') {
            return;
        }

        $user->afterSave(fn ($user) => $this->passwords->mark((int) $user->id));
    }
}
