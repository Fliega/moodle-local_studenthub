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

namespace local_studenthub\output;

use local_studenthub\local\config;
use local_studenthub\local\layout;
use local_studenthub\local\views;
use local_studenthub\search\ai_helper;
use local_studenthub\widgets\registry;
use renderer_base;

/**
 * The hub page: header, switcher, shortcuts, search, widget grid and the customize drawer.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hub implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param string $view The view to show.
     * @param int $userid
     */
    public function __construct(
        /** @var string View. */
        protected readonly string $view,
        /** @var int User id. */
        protected readonly int $userid,
    ) {
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $layout = layout::effective($this->view, $this->userid);
        $widgets = registry::for_view($this->view);
        $columns = [];
        foreach (layout::COLUMNS as $column) {
            $items = [];
            foreach ($layout[$column] as $name) {
                $widget = $widgets[$name];
                $hidden = in_array($name, $layout['hidden'], true) && !$widget->urgent($this->userid);
                $item = ['name' => $name, 'title' => $widget->title(), 'hidden' => $hidden,
                    'locked' => in_array($name, $layout['locked'], true), 'async' => $widget->async() || $hidden,
                    'template' => $widget->template(), 'html' => ''];
                // Hidden widgets cost nothing: they are loaded only if the user shows them again.
                if (!$item['async']) {
                    $item['html'] = $output->render_from_template($widget->template(), $widget->export($this->userid, $layout));
                }
                $items[] = $item;
            }
            $columns[$column] = $items;
        }
        $available = views::available($this->userid);
        $switcher = [];
        foreach ($available as $view) {
            $switcher[] = ['view' => $view, 'label' => get_string('view_' . $view, 'local_studenthub'),
                'url' => (new \moodle_url('/local/studenthub/index.php', ['view' => $view]))->out(false),
                'active' => $view === $this->view];
        }
        $drawer = [];
        foreach (layout::COLUMNS as $column) {
            $drawer[$column] = array_map(static fn($item) => ['name' => $item['name'], 'title' => $item['title'],
                'visible' => !$item['hidden'], 'locked' => $item['locked']], $columns[$column]);
        }
        $shortcuts = $layout['shortcuts'];
        foreach ($shortcuts as $i => &$shortcut) {
            $shortcut['index'] = $i;
            $shortcut['href'] = (new \moodle_url($shortcut['url']))->out(false);
        }
        unset($shortcut);
        $broadcast = config::str('broadcast');
        return [
            'view' => $this->view,
            'viewlabel' => get_string('view_' . $this->view, 'local_studenthub'),
            'greeting' => get_string('greeting', 'local_studenthub', (object)[
                'name' => format_string($USER->firstname, true, ['escape' => false]),
                'date' => userdate(time(), get_string('strftimedaydate', 'langconfig')),
            ]),
            'hasswitcher' => count($available) > 1,
            'switcher' => $switcher,
            'shortcuts' => $shortcuts,
            'canpin' => count($shortcuts) < config::int('maxshortcuts'),
            'searchplaceholder' => get_string('searchplaceholder_' . $this->view, 'local_studenthub'),
            'aiavailable' => ai_helper::available(),
            'hasbroadcast' => $broadcast !== '',
            'broadcast' => format_text($broadcast, FORMAT_HTML, ['context' => \context_system::instance()]),
            'broadcastclass' => in_array(config::str('broadcastlevel'), ['info', 'warning', 'danger', 'success'], true)
                ? config::str('broadcastlevel') : 'info',
            'density' => $layout['density'],
            'compact' => $layout['density'] === 'compact',
            'main' => $columns['main'],
            'side' => $columns['side'],
            'drawermain' => $drawer['main'],
            'drawerside' => $drawer['side'],
            'personal' => $layout['personal'],
        ];
    }

    /**
     * Options for the JavaScript.
     *
     * @return array
     */
    public function js_options(): array {
        $layout = layout::effective($this->view, $this->userid);
        return ['view' => $this->view, 'layout' => [
            'main' => $layout['main'], 'side' => $layout['side'], 'hidden' => $layout['hidden'], 'locked' => $layout['locked'],
            'density' => $layout['density'], 'courseview' => $layout['courseview'], 'shortcuts' => $layout['shortcuts'],
        ], 'maxshortcuts' => config::int('maxshortcuts'), 'ai' => ai_helper::available()];
    }
}
