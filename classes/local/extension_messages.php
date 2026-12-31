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

declare(strict_types=1);

namespace local_studenthub\local;

/**
 * Notifications about requests for more time.
 *
 * They name the assignment and the dates, never the explanation of the student: a notification can leave the site by email.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class extension_messages {
    /**
     * Tells the teachers about a new request.
     *
     * @param \stdClass $request
     * @param \cm_info $cm
     * @param \stdClass[] $teachers
     * @return void
     */
    public static function requested(\stdClass $request, \cm_info $cm, array $teachers): void {
        $student = \core_user::get_user((int)$request->userid, '*', MUST_EXIST);
        foreach ($teachers as $teacher) {
            self::send('extensionrequest', $teacher, $cm, 'teacher', static fn(): array => [
                get_string('extmsgrequest', 'local_studenthub', ['name' => fullname($student), 'activity' => self::activity($cm)]),
                get_string('extmsgrequestbody', 'local_studenthub', [
                    'name' => fullname($student),
                    'activity' => self::activity($cm),
                    'course' => self::course($cm),
                    'date' => self::date((int)$request->requesteddate, $teacher),
                ]),
            ]);
        }
    }

    /**
     * Tells the student about the answer.
     *
     * @param \stdClass $request
     * @param \cm_info $cm
     * @return void
     */
    public static function decided(\stdClass $request, \cm_info $cm): void {
        $student = \core_user::get_user((int)$request->userid, '*', MUST_EXIST);
        $key = (int)$request->status === extension_requests::APPROVED ? 'extmsgapproved' : 'extmsgdeclined';
        self::send('extensiondecision', $student, $cm, 'student', static fn(): array => [
            get_string($key, 'local_studenthub', self::activity($cm)),
            get_string($key . 'body', 'local_studenthub', [
                'activity' => self::activity($cm),
                'course' => self::course($cm),
                'date' => self::date((int)$request->granteddate, $student),
            ]),
        ]);
    }

    /**
     * Sends one notification in the language of its reader.
     *
     * @param string $provider
     * @param \stdClass $to
     * @param \cm_info $cm
     * @param string $view View of the hub the notification leads to.
     * @param \Closure $texts Returns subject and text, both plain.
     * @return void
     */
    private static function send(string $provider, \stdClass $to, \cm_info $cm, string $view, \Closure $texts): void {
        $previous = force_current_language($to->lang ?: get_newuser_language());
        try {
            [$subject, $text] = $texts();
            $linkname = config::hub_label();
        } finally {
            force_current_language($previous);
        }
        $message = new \core\message\message();
        $message->component = 'local_studenthub';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $to;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = \html_writer::tag('p', s($text));
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->courseid = (int)$cm->course;
        $message->contexturl = (new \moodle_url('/local/studenthub/index.php', ['view' => $view]))->out(false);
        $message->contexturlname = $linkname;
        message_send($message);
    }

    /**
     * Name of the assignment as plain text.
     *
     * @param \cm_info $cm
     * @return string
     */
    private static function activity(\cm_info $cm): string {
        return $cm->get_formatted_name(['escape' => false]);
    }

    /**
     * Name of the course as plain text.
     *
     * @param \cm_info $cm
     * @return string
     */
    private static function course(\cm_info $cm): string {
        return format_string($cm->get_course()->fullname, true, [
            'context' => \context_course::instance((int)$cm->course),
            'escape' => false,
        ]);
    }

    /**
     * A date in the time zone of the reader.
     *
     * @param int $time
     * @param \stdClass $reader
     * @return string
     */
    private static function date(int $time, \stdClass $reader): string {
        return userdate($time, get_string('strftimedatetime', 'langconfig'), \core_date::get_user_timezone($reader));
    }
}
