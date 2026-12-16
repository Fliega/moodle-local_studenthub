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
 * Geometry for the small SVG charts, so templates stay free of arithmetic and charts work without JavaScript.
 *
 * @package    local_studenthub
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class charts {

    /**
     * Radar chart in a 240 x 200 box: grid rings, spokes, the value polygon and label positions.
     *
     * @param array[] $axes Each with label (or name) and value 0 to 100.
     * @return array
     */
    public static function radar(array $axes): array {
        $cx = 120.0;
        $cy = 100.0;
        $r = 66.0;
        $n = count($axes);
        if ($n < 3) {
            return ['hasradar' => false];
        }
        $point = static function(int $i, float $scale) use ($cx, $cy, $r, $n): array {
            $angle = -M_PI / 2 + 2 * M_PI * $i / $n;
            return [round($cx + cos($angle) * $r * $scale, 1), round($cy + sin($angle) * $r * $scale, 1)];
        };
        $rings = [];
        foreach ([0.25, 0.5, 0.75, 1.0] as $scale) {
            $rings[] = ['points' => implode(' ', array_map(static fn($i) => implode(',', $point($i, $scale)), range(0, $n - 1)))];
        }
        $spokes = [];
        $labels = [];
        $values = [];
        $dots = [];
        foreach (array_values($axes) as $i => $axis) {
            [$x, $y] = $point($i, 1.0);
            $spokes[] = ['x' => $x, 'y' => $y];
            [$lx, $ly] = $point($i, 1.22);
            $anchor = abs($lx - $cx) < 8 ? 'middle' : ($lx > $cx ? 'start' : 'end');
            $value = max(0, min(100, (int)($axis['value'] ?? 0)));
            $label = (string)($axis['label'] ?? $axis['name'] ?? '');
            $labels[] = ['x' => $lx, 'y' => round($ly + 4, 1), 'anchor' => $anchor,
                'text' => \core_text::strlen($label) > 18 ? \core_text::substr($label, 0, 17) . '…' : $label,
                'full' => $label, 'value' => $value];
            [$vx, $vy] = $point($i, max(0.04, $value / 100));
            $values[] = $vx . ',' . $vy;
            $dots[] = ['x' => $vx, 'y' => $vy];
        }
        return ['hasradar' => true, 'cx' => $cx, 'cy' => $cy, 'rings' => $rings, 'spokes' => $spokes, 'labels' => $labels,
            'polygon' => implode(' ', $values), 'dots' => $dots];
    }

    /**
     * Bar and line chart of daily values in a 320 x 150 box.
     *
     * @param array[] $days Each with label and value.
     * @return array
     */
    public static function bars(array $days): array {
        $max = max(1, ...array_map(static fn($d) => (int)$d['value'], $days ?: [['value' => 1]]));
        $n = max(1, count($days));
        $slot = 300 / $n;
        $bars = [];
        $line = [];
        foreach (array_values($days) as $i => $day) {
            $h = round(110 * (int)$day['value'] / $max, 1);
            $x = round(10 + $i * $slot + $slot * 0.2, 1);
            $w = round($slot * 0.6, 1);
            $bars[] = ['x' => $x, 'y' => round(120 - $h, 1), 'w' => $w, 'h' => $h, 'label' => $day['label'],
                'lx' => round($x + $w / 2, 1), 'value' => (int)$day['value']];
            $line[] = round($x + $w / 2, 1) . ',' . round(120 - $h, 1);
            $bars[count($bars) - 1]['cy'] = round(120 - $h, 1);
        }
        return ['bars' => $bars, 'line' => implode(' ', $line), 'max' => $max];
    }
}
