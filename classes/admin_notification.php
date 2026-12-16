<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Email notifications to the primary site administrator.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_imageoptimizer;

/**
 * Sends administrative email notifications.
 */
class admin_notification {
    /**
     * Send an email, reporting disabled or undeliverable recipients as failure.
     *
     * @param string $subject email subject
     * @param string $body plain-text email body
     * @return bool whether Moodle accepted the email for delivery
     */
    public static function send(string $subject, string $body): bool {
        if (!self::can_receive()) {
            mtrace('tool_imageoptimizer: email is disabled or the primary administrator cannot receive email.');
            return false;
        }
        return email_to_user(get_admin(), \core_user::get_noreply_user(), $subject, $body);
    }

    /**
     * Whether the site sends email and the primary administrator can receive it.
     *
     * @return bool false when email is switched off or the account cannot receive it
     */
    public static function can_receive(): bool {
        global $CFG;

        $admin = get_admin();
        return empty($CFG->noemailever) && $admin && empty($admin->suspended) &&
            !(isset($admin->auth) && $admin->auth === 'nologin') &&
            strcasecmp(substr($admin->email ?? '', -8), '.invalid') !== 0;
    }
}
