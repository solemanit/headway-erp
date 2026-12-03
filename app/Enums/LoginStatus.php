<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Outcome of an authentication event recorded in login_activities.
 */
enum LoginStatus: string
{
    use EnumHelpers;

    /** Valid credentials, active account: a session or token was issued. */
    case Success = 'success';

    /** Unknown email or wrong password. */
    case Failed = 'failed';

    /** Refused despite the request reaching the login endpoint (inactive account, rate limited). */
    case Blocked = 'blocked';

    /** The user signed out (session ended or token revoked). */
    case Logout = 'logout';
}
