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

declare(strict_types=1);

namespace mod_praisonslotpoll;

use core\context\module;
use core\di;
use moodle_exception;

/**
 * Optional Moodle Core AI helper for mod_praisonslotpoll.
 *
 * Uses Moodle's native core_ai subsystem when configured and accepted by the user.
 * Never transmits student names, emails, or other PII to AI providers.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_helper {
    /**
     * Check whether Moodle Core AI text generation is enabled and accepted for the user in this context.
     *
     * @param module $context The module context.
     * @param int $userid The user ID.
     * @return bool
     */
    public static function is_available(module $context, int $userid): bool {
        if (
            !class_exists(\core_ai\manager::class)
            || !class_exists(\core_ai\aiactions\generate_text::class)
        ) {
            return false;
        }

        try {
            $manager = di::get(\core_ai\manager::class);
            $actionclass = \core_ai\aiactions\generate_text::class;
            $providers = $manager->get_providers_for_actions([$actionclass], true);
            if (empty($providers[$actionclass])) {
                return false;
            }

            if (
                method_exists($manager, 'is_action_enabled_in_context')
                && !$manager->is_action_enabled_in_context($context, $actionclass)
            ) {
                return false;
            }

            if (!\core_ai\manager::get_user_policy_status($userid)) {
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Draft a plain-text confirmation note for a selected slot using Moodle Core AI.
     *
     * Sends only the poll title, slot schedule/location, and anonymous vote totals (zero PII).
     *
     * @param manager $pollmanager The poll manager instance.
     * @param int $optionid The target slot option ID.
     * @param int $userid The requesting teacher's user ID.
     * @param int $groupid Optional group ID scope (0 for all participants).
     * @return string Plain-text draft confirmation note.
     * @throws moodle_exception If the poll is confirmed, group/option is invalid, AI is unavailable, or generation fails.
     */
    public static function draft_confirmation_note(
        manager $pollmanager,
        int $optionid,
        int $userid,
        int $groupid = 0
    ): string {
        if ($pollmanager->is_confirmed()) {
            throw new moodle_exception('error:pollconfirmed', 'mod_praisonslotpoll');
        }

        if ($groupid < 0 || !$pollmanager->is_user_allowed_in_group($userid, $groupid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $option = $pollmanager->get_option($optionid);
        if ($option === null || !empty($option->isarchived)) {
            throw new moodle_exception('error:invalidoption', 'mod_praisonslotpoll');
        }

        $optiongroupid = (int) $option->groupid;
        if ($optiongroupid > 0) {
            if (
                !$pollmanager->is_user_allowed_in_group($userid, $optiongroupid)
                || ($groupid !== 0 && $groupid !== $optiongroupid)
            ) {
                throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
            }
            $groupid = $optiongroupid;
        }

        $context = $pollmanager->get_context();
        if (!self::is_available($context, $userid)) {
            throw new moodle_exception('error:aiunavailable', 'mod_praisonslotpoll');
        }

        $instance = $pollmanager->get_instance();
        $polltitle = trim(strip_tags(format_string($instance->name, true, ['context' => $context])));
        $slotlabel = manager::format_option_label($option);
        $counts = $pollmanager->get_vote_counts($groupid);
        $slotvotes = (int) ($counts[$optionid] ?? 0);
        $totalvoters = $pollmanager->count_distinct_voters($groupid);

        $locationline = '';
        if (!empty($option->location)) {
            $cleanloc = trim(strip_tags(format_string($option->location, true, ['context' => $context])));
            $locationline = "Location: {$cleanloc}\n";
        }

        $prompt = "Write a brief, friendly, plain-text confirmation note (2-3 sentences, no markdown, no HTML) "
            . "to inform course participants that a meeting time slot has been confirmed.\n"
            . "Activity: {$polltitle}\n"
            . "Confirmed slot: {$slotlabel}\n"
            . $locationline
            . "Votes for this slot: {$slotvotes} out of {$totalvoters} respondents.\n"
            . "Do not include any placeholder names or email addresses.";

        return self::generate_plain_text($context, $userid, $prompt);
    }

    /**
     * Summarize anonymous availability counts across active slots and recommend the best time.
     *
     * Sends only aggregated slot counts and schedule details — zero student PII.
     *
     * @param manager $pollmanager The poll manager instance.
     * @param int $userid The requesting user ID.
     * @param int $groupid Optional group ID filter.
     * @return string Plain-text availability summary.
     * @throws moodle_exception If AI is unavailable or generation fails.
     */
    public static function summarize_availability(manager $pollmanager, int $userid, int $groupid = 0): string {
        if ($groupid < 0 || !$pollmanager->is_user_allowed_in_group($userid, $groupid)) {
            throw new moodle_exception('error:invalidgroup', 'mod_praisonslotpoll');
        }

        $context = $pollmanager->get_context();
        if (!self::is_available($context, $userid)) {
            throw new moodle_exception('error:aiunavailable', 'mod_praisonslotpoll');
        }

        $instance = $pollmanager->get_instance();
        $polltitle = trim(strip_tags(format_string($instance->name, true, ['context' => $context])));
        $options = $pollmanager->get_options(false, $groupid);
        $counts = $pollmanager->get_vote_counts($groupid);
        $totalvoters = $pollmanager->count_distinct_voters($groupid);

        $lines = [];
        foreach ($options as $option) {
            $optid = (int) $option->id;
            $label = manager::format_option_label($option);
            $votecount = (int) ($counts[$optid] ?? 0);
            $limit = $pollmanager->get_effective_max_votes($option);
            $limittext = $limit > 0 ? " (limit {$limit})" : '';
            $lines[] = "- {$label}: {$votecount} votes{$limittext}";
        }

        $slotsummary = !empty($lines) ? implode("\n", $lines) : '- No active slots.';

        $prompt = "Provide a concise plain-text summary (3-4 sentences, no markdown, no HTML) of the following "
            . "anonymous scheduling poll results and recommend the best time slot to confirm.\n"
            . "Activity: {$polltitle}\n"
            . "Total respondents: {$totalvoters}\n"
            . "Slot counts:\n{$slotsummary}";

        return self::generate_plain_text($context, $userid, $prompt);
    }

    /**
     * Execute a core_ai generate_text action and return sanitized plain text.
     *
     * @param module $context The module context.
     * @param int $userid The requesting user ID.
     * @param string $prompt The sanitized prompt text.
     * @return string
     * @throws moodle_exception If generation fails or returns empty content.
     */
    protected static function generate_plain_text(module $context, int $userid, string $prompt): string {
        $manager = di::get(\core_ai\manager::class);
        $action = new \core_ai\aiactions\generate_text(
            contextid: (int) $context->id,
            userid: $userid,
            prompttext: $prompt,
        );

        $response = $manager->process_action($action);
        if (!$response->get_success()) {
            throw new moodle_exception('error:aigenerationfailed', 'mod_praisonslotpoll');
        }

        $data = $response->get_response_data();
        $generated = trim(strip_tags((string) ($data['generatedcontent'] ?? '')));
        if ($generated === '') {
            throw new moodle_exception('error:aigenerationfailed', 'mod_praisonslotpoll');
        }

        return $generated;
    }
}
