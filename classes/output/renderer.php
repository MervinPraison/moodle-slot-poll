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

namespace mod_praisonslotpoll\output;

use plugin_renderer_base;

/**
 * Renderer for PraisonAI Slot Poll.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {
    /**
     * Render the main slot poll view page.
     *
     * @param view_page $page The view page renderable.
     * @return string Rendered HTML.
     */
    public function render_view_page(view_page $page): string {
        $data = $page->export_for_template($this);
        return $this->render_from_template('mod_praisonslotpoll/view_page', $data);
    }

    /**
     * Render the teacher response report page.
     *
     * @param report_page $page The report page renderable.
     * @return string Rendered HTML.
     */
    public function render_report_page(report_page $page): string {
        $data = $page->export_for_template($this);
        return $this->render_from_template('mod_praisonslotpoll/report_page', $data);
    }
}
