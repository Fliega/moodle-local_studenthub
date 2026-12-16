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

namespace local_studenthub\admin;

use local_studenthub\local\layout;
use local_studenthub\widgets\registry;

/**
 * Admin setting: the default layout of one view.
 *
 * For every widget of the view the Admin chooses the column (or switches it off for everybody), the position,
 * whether it starts hidden, and whether it is locked so nobody can hide it.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_blueprint extends \admin_setting {

    /**
     * Constructor.
     *
     * @param string $view student, teacher or admin.
     * @param string $visiblename
     * @param string $description
     */
    public function __construct(
        /** @var string View. */
        protected string $view,
        string $visiblename,
        string $description,
    ) {
        parent::__construct('local_studenthub/blueprint_' . $view, $visiblename, $description, '');
    }

    /**
     * Stored value, or the catalogue default as JSON.
     *
     * @return string|null
     */
    public function get_setting() {
        $value = $this->config_read($this->name);
        return $value === null || $value === '' ? json_encode(layout::default_blueprint($this->view)) : $value;
    }

    /**
     * Default value.
     *
     * @return string
     */
    public function get_defaultsetting() {
        return json_encode(layout::default_blueprint($this->view));
    }

    /**
     * Saves the form data.
     *
     * @param mixed $data Widget name to ['column' => main|side|off, 'order' => int, 'hidden' => 0|1, 'locked' => 0|1].
     * @return string Empty on success, else the error.
     */
    public function write_setting($data) {
        if (!is_array($data)) {
            // The admin tree writes defaults as a string on install.
            return $this->config_write($this->name, (string)$data) ? '' : get_string('errorsetting', 'admin');
        }
        $widgets = registry::for_view($this->view);
        $rows = [];
        foreach ($widgets as $name => $widget) {
            $row = (array)($data[$name] ?? []);
            $column = in_array($row['column'] ?? '', ['main', 'side', 'off'], true) ? $row['column'] : $widget->column();
            $rows[] = ['name' => $name, 'column' => $column, 'order' => (int)($row['order'] ?? 0),
                'hidden' => !empty($row['hidden']), 'locked' => !empty($row['locked'])];
        }
        usort($rows, static fn($a, $b) => $a['order'] <=> $b['order']);
        $bp = ['main' => [], 'side' => [], 'hidden' => [], 'locked' => [], 'disabled' => []];
        foreach ($rows as $row) {
            if ($row['column'] === 'off') {
                if ($row['locked']) {
                    return get_string('errorlockedoff', 'local_studenthub');
                }
                $bp['disabled'][] = $row['name'];
                $bp[$widgets[$row['name']]->column()][] = $row['name'];
                continue;
            }
            $bp[$row['column']][] = $row['name'];
            if ($row['locked']) {
                $bp['locked'][] = $row['name'];
            } else if ($row['hidden']) {
                $bp['hidden'][] = $row['name'];
            }
        }
        return $this->config_write($this->name, json_encode($bp)) ? '' : get_string('errorsetting', 'admin');
    }

    /**
     * The editor table.
     *
     * @param mixed $data
     * @param string $query
     * @return string
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;
        $bp = json_decode(is_string($data) ? $data : (string)$this->get_setting(), true) ?: layout::default_blueprint($this->view);
        $rows = [];
        $order = 1;
        foreach (layout::COLUMNS as $column) {
            foreach ((array)($bp[$column] ?? []) as $name) {
                $widget = registry::get($name);
                if (!$widget || $widget->view() !== $this->view) {
                    continue;
                }
                $off = in_array($name, (array)($bp['disabled'] ?? []), true);
                $rows[] = [
                    'name' => $name,
                    'title' => $widget->title(),
                    'field' => $this->get_full_name() . '[' . $name . ']',
                    'id' => $this->get_id() . '_' . $name,
                    'order' => $order++,
                    'main' => !$off && $column === 'main',
                    'side' => !$off && $column === 'side',
                    'off' => $off,
                    'hidden' => in_array($name, (array)($bp['hidden'] ?? []), true),
                    'locked' => in_array($name, (array)($bp['locked'] ?? []), true),
                ];
            }
        }
        $html = $OUTPUT->render_from_template('local_studenthub/setting_blueprint', ['rows' => $rows]);
        return format_admin_setting($this, $this->visiblename, $html, $this->description, false, '', null, $query);
    }
}
