<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_emailstudents\local;

use context;
use context_course;
use context_system;
use stdClass;

/**
 * Which user fields a sender may see, and so filter by or put in an email.
 *
 * The rules follow Moodle's own: custom profile field visibility (as in
 * profile_field_base::is_visible()), the identity fields setting (showuseridentity) and
 * the hidden user fields setting (hiddenuserfields). The sender is passed in explicitly,
 * because emails are personalised later by a background task.
 *
 * @package    local_emailstudents
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_access {
    /** @var context Course context, or system context for site-level emails. */
    protected $context;

    /** @var int Sender user id. */
    protected $userid;

    /** @var array Cached answers. */
    protected $cache = [];

    /**
     * Constructor.
     *
     * @param context $context Context the sender works in.
     * @param int $userid Sender.
     */
    public function __construct(context $context, int $userid) {
        $this->context = $context;
        $this->userid = $userid;
    }

    /**
     * Build for a sender working in a course (or at site level when 0).
     *
     * @param int $courseid
     * @param int $userid
     * @return self
     */
    public static function for_course(int $courseid, int $userid): self {
        $context = ($courseid && $courseid != SITEID) ? context_course::instance($courseid) : context_system::instance();
        return new self($context, $userid);
    }

    /**
     * Does the sender have a capability (cached)?
     *
     * @param string $capability
     * @param context $context
     * @return bool
     */
    protected function can(string $capability, context $context): bool {
        $key = $capability . '@' . $context->id;
        if (!array_key_exists($key, $this->cache)) {
            $this->cache[$key] = $this->userid > 0 && has_capability($capability, $context, $this->userid);
        }
        return $this->cache[$key];
    }

    /**
     * May the sender see all details of other users (site level)?
     *
     * @return bool
     */
    protected function can_view_all_details(): bool {
        return $this->can('moodle/user:viewalldetails', context_system::instance());
    }

    /**
     * Is a field one of the site's identity fields, shown to this sender?
     *
     * @param string $field Core field name, or profile_field_<shortname>.
     * @return bool
     */
    protected function is_identity_field(string $field): bool {
        global $CFG;
        $identity = array_filter(array_map('trim', explode(',', (string) ($CFG->showuseridentity ?? ''))));
        return in_array($field, $identity, true) && $this->can('moodle/site:viewuseridentity', $this->context);
    }

    /**
     * May the sender see fields the site hides in user profiles (hiddenuserfields)?
     *
     * @return bool
     */
    protected function can_view_hidden_fields(): bool {
        if ($this->context instanceof context_course) {
            return $this->can('moodle/course:viewhiddenuserfields', $this->context);
        }
        return $this->can('moodle/user:viewhiddendetails', context_system::instance());
    }

    /**
     * Is a core profile field listed in hiddenuserfields?
     *
     * @param string $field
     * @return bool
     */
    protected static function is_hidden_by_site(string $field): bool {
        global $CFG;
        $hidden = array_filter(array_map('trim', explode(',', (string) ($CFG->hiddenuserfields ?? ''))));
        return in_array($field, $hidden, true);
    }

    /**
     * May the sender see this core user field of other users?
     *
     * @param string $field email, username, idnumber, institution, department, city, country or lastaccess.
     * @return bool
     */
    public function can_see_core(string $field): bool {
        if ($this->can_view_all_details()) {
            return true;
        }
        switch ($field) {
            case 'city':
            case 'country':
                // Shown on profiles unless the site hides them; also shown when an identity field.
                return $this->is_identity_field($field) || !self::is_hidden_by_site($field) || $this->can_view_hidden_fields();
            case 'lastaccess':
                return !self::is_hidden_by_site($field) || $this->can_view_hidden_fields();
            case 'email':
            case 'username':
            case 'idnumber':
            case 'institution':
            case 'department':
                return $this->is_identity_field($field);
            default:
                return false;
        }
    }

    /**
     * May the sender see this custom profile field of other users?
     *
     * @param stdClass $field Record from user_info_field (needs shortname and visible).
     * @return bool
     */
    public function can_see_custom(stdClass $field): bool {
        if ($this->is_identity_field('profile_field_' . $field->shortname)) {
            return true;
        }
        switch ((string) $field->visible) {
            case '2': // PROFILE_VISIBLE_ALL.
                return true;
            case '3': // PROFILE_VISIBLE_TEACHERS.
                return $this->can('moodle/site:viewuseridentity', $this->context) || $this->can_view_all_details();
            case '1': // PROFILE_VISIBLE_PRIVATE.
                return $this->can('moodle/user:viewalldetails', $this->context) || $this->can_view_all_details();
            default: // PROFILE_VISIBLE_NONE.
                return $this->can_view_all_details();
        }
    }

    /**
     * Custom profile fields the sender may see.
     *
     * @return stdClass[] id => field
     */
    public function visible_custom_fields(): array {
        return array_filter(\local_emailstudents\helper::custom_profile_fields(), fn($f) => $this->can_see_custom($f));
    }

    /**
     * May the sender use this placeholder (tag without braces)?
     *
     * Tags that do not show a user field (course, sender, site tags) are always allowed.
     *
     * @param string $tag
     * @return bool
     */
    public function can_use_tag(string $tag): bool {
        if (array_key_exists('tag:' . $tag, $this->cache)) {
            return $this->cache['tag:' . $tag];
        }
        if (strpos($tag, 'profile_') === 0) {
            $short = substr($tag, 8);
            $ok = false;
            foreach ($this->visible_custom_fields() as $field) {
                if ($field->shortname === $short) {
                    $ok = true;
                    break;
                }
            }
        } else if (in_array($tag, ['email', 'username', 'idnumber', 'institution', 'department', 'city'], true)) {
            $ok = $this->can_see_core($tag);
        } else if (in_array($tag, ['lastaccess', 'daysinactive'], true)) {
            $ok = $this->can_see_core('lastaccess');
        } else {
            $ok = true;
        }
        $this->cache['tag:' . $tag] = $ok;
        return $ok;
    }
}
