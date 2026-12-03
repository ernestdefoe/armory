<?php

namespace ErnestDefoe\Armory;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Members who signed up through Battle.net have no password they know (core
 * gives them a random one). They're listed in armory_password_pending until
 * they choose one, so turning Battle.net sign-in off later never locks them
 * out. Any password change (this prompt, Forgot password, an admin) clears it.
 */
class BattlenetPassword
{
    public const TABLE = 'armory_password_pending';

    public function __construct(
        protected ConnectionInterface $db,
        protected SettingsRepositoryInterface $settings,
    ) {
    }

    /** Whether the admin setting asks Battle.net members to set a password. */
    public function required(): bool
    {
        return (bool) (int) $this->settings->get('armory.require_password');
    }

    public function pending(User $user): bool
    {
        return ! $user->isGuest() && $this->db->table(self::TABLE)->where('user_id', $user->id)->exists();
    }

    public function mark(int $userId): void
    {
        $this->db->table(self::TABLE)->insertOrIgnore(['user_id' => $userId, 'created_at' => Carbon::now()]);
    }

    public function clear(int $userId): void
    {
        $this->db->table(self::TABLE)->where('user_id', $userId)->delete();
    }
}
