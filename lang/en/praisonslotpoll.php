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
 * English language strings for mod_praisonslotpoll.
 *
 * @package    mod_praisonslotpoll
 * @copyright  2026 Mervin Praison
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitydate:confirmedslot'] = 'Confirmed session:';
$string['addmoreslots'] = 'Add 2 more time slots';
$string['ai:draftnote'] = 'Draft confirmation note with AI';
$string['ai:draftnoteheading'] = 'AI-drafted confirmation note';
$string['ai:generating'] = 'Generating with AI...';
$string['ai:summarize'] = 'Summarize availability with AI';
$string['ai:summaryheading'] = 'AI availability summary';
$string['aidraftgenerated'] = 'AI confirmation note draft generated. Review and edit before confirming.';
$string['aidraftheading'] = 'AI-drafted confirmation note';
$string['aidraftnote'] = 'Draft confirmation note with AI';
$string['aidraftslotlabel'] = 'Slot to draft note for';
$string['aisummarygenerated'] = 'AI availability summary generated.';
$string['aisummaryheading'] = 'AI availability summary';
$string['allowmultiple'] = 'Allow selecting multiple slots';
$string['allowmultiple_help'] = 'If enabled, participants can vote for more than one time slot that works for them. If disabled, each participant may select only one slot.';
$string['allowretract'] = 'Allow participants to change or retract votes';
$string['allowretract_help'] = 'If enabled, participants can update or clear their votes until the poll closes or a slot is confirmed.';
$string['allparticipants'] = 'All participants';
$string['archivedslot'] = 'Archived';
$string['available'] = 'Available';
$string['backtopoll'] = 'Back to poll';
$string['bestslot'] = 'Most popular';
$string['calendaradded'] = 'Added to course calendar';
$string['castvote'] = 'Submit availability';
$string['closeat'] = 'Close voting on';
$string['closeat_help'] = 'Optional date and time after which participants can no longer submit or change votes.';
$string['closed'] = 'Closed';
$string['closedon'] = 'Closed on {$a}';
$string['closesat'] = 'Closes {$a}';
$string['closeson'] = 'Closes on {$a}';
$string['completiondetail:vote'] = 'Submit availability vote';
$string['completionvote'] = 'Participant must vote in this slot poll';
$string['confirm'] = 'Confirm';
$string['confirmaction'] = 'Confirm this slot';
$string['confirmactionbody'] = 'Are you sure you want to proceed with this action?';
$string['confirmactiontitle'] = 'Confirm action';
$string['confirmationnote'] = 'Confirmation note';
$string['confirmedbadge'] = 'Confirmed';
$string['confirmedbanner'] = 'Confirmed time slot';
$string['confirmedby'] = 'Confirmed by {$a}';
$string['confirmedslot'] = 'Confirmed slot';
$string['confirmedslotheading'] = 'Confirmed time slot';
$string['confirmmodaltitle'] = 'Confirm time slot';
$string['confirmnote'] = 'Confirmation note';
$string['confirmnoteplaceholder'] = 'Optional instructions, meeting link, or preparation notes for participants';
$string['confirmslot'] = 'Confirm slot';
$string['confirmslotheading'] = 'Confirm winning time slot';
$string['confirmslotmodalbody'] = 'Confirming this slot closes voting, optionally creates a calendar event, and notifies participants.';
$string['confirmslotmodaltitle'] = 'Confirm time slot';
$string['createcalendar'] = 'Create calendar event on confirmation';
$string['createcalendar_help'] = 'When enabled, confirming a slot automatically creates or updates a Moodle calendar event by default.';
$string['createcalendarevent'] = 'Create or update Moodle calendar event';
$string['downloadical'] = 'Download calendar invite (.ics)';
$string['duedate'] = 'Voting closes';
$string['error:aigenerationfailed'] = 'AI text generation failed. Please try again or enter the text manually.';
$string['error:aiunavailable'] = 'Moodle AI text generation is not currently available or enabled in this context.';
$string['error:atleastoneslot'] = 'You must include at least one valid time slot.';
$string['error:endbeforestart'] = 'The slot end time must be after the start time.';
$string['error:invalidgroup'] = 'You do not have permission to access or vote in the selected group.';
$string['error:invalidoption'] = 'The selected time slot is invalid or no longer active.';
$string['error:locktimeout'] = 'Could not acquire a voting lock in time. Please try submitting again.';
$string['error:multiplenotallowed'] = 'Only a single time slot may be selected in this poll.';
$string['error:negativemaxvotes'] = 'Maximum votes must be zero (unlimited) or a positive integer.';
$string['error:nooptionselected'] = 'Please select at least one time slot before submitting.';
$string['error:notconfirmed'] = 'No time slot has been confirmed for this poll yet.';
$string['error:pollclosed'] = 'This slot poll is closed and no longer accepts votes.';
$string['error:retractnotallowed'] = 'Changing or retracting previously submitted votes is disabled for this poll.';
$string['error:slotfull'] = 'One or more selected time slots have already reached capacity.';
$string['eventpollreopened'] = 'Slot poll reopened';
$string['eventslotconfirmed'] = 'Time slot confirmed';
$string['eventvoteretracted'] = 'Slot poll votes retracted';
$string['eventvotesubmitted'] = 'Slot poll votes submitted';
$string['export'] = 'Export';
$string['export:csv'] = 'Download responses';
$string['export:lastvoted'] = 'Last updated';
$string['export:status'] = 'Vote status';
$string['exportformat'] = 'Export format';
$string['exportresponses'] = 'Export responses';
$string['exportresults'] = 'Export results';
$string['full'] = 'Full';
$string['generateaisummary'] = 'Generate AI availability summary';
$string['icalsummary'] = 'Confirmed session for {$a}';
$string['includeslot'] = 'Include this time slot';
$string['invaliddataformat'] = 'The requested export format is invalid or disabled.';
$string['lastupdated'] = 'Last updated';
$string['lastvoted'] = 'Last updated';
$string['location'] = 'Location';
$string['maxvotes'] = 'Capacity';
$string['maxvotesperoption'] = 'Default maximum votes per slot';
$string['maxvotesperoption_help'] = 'Maximum number of participants allowed to select each slot by default. Set to 0 for unlimited capacity. Individual slots may override this limit.';
$string['message:slotconfirmedbody'] = 'A time slot has been confirmed for "{$a->pollname}" in {$a->coursename}: {$a->slot}.';
$string['message:slotconfirmedsmall'] = '{$a->pollname}: confirmed for {$a->slot}';
$string['message:slotconfirmedsubject'] = 'Confirmed slot: {$a->pollname}';
$string['messageprovider:slotconfirmed'] = 'Confirmed time slot notifications';
$string['missingidandcmid'] = 'You must specify a course module ID or a poll instance ID.';
$string['modulename'] = 'PraisonAI Slot Poll';
$string['modulename_help'] = '#### Key features
* Propose multiple candidate date and time slots with optional labels, locations, and capacity limits
* Display every slot in each participant\'s local Moodle timezone
* Confirm the winning slot in one click, add a course or group calendar event, and notify participants
* Export participant availability matrices or download an .ics calendar invite

#### Ways to use it
* Schedule group tutorials, office hours, viva slots, or project meetings
* Coordinate separate time slots per Moodle group using Separate Groups mode
* Collect quick availability votes with optional completion tracking';
$string['modulename_link'] = 'mod/praisonslotpoll/view';
$string['modulename_summary'] = 'Run a timezone-aware time-slot poll, confirm the winning session, and add it to the Moodle calendar.';
$string['modulename_tip'] = 'Tip: Set a per-slot capacity limit to turn a slot poll into a first-come, first-served booking sheet.';
$string['modulenameplural'] = 'PraisonAI Slot Polls';
$string['myvotes'] = 'Your selected slots';
$string['noactivities'] = 'There are no PraisonAI Slot Poll activities in this course.';
$string['nooptions'] = 'No candidate time slots are currently available.';
$string['nooptionsavailable'] = 'No candidate time slots are currently available.';
$string['noparticipants'] = 'No participants found for the selected group.';
$string['noresponsesyet'] = 'No responses have been submitted yet.';
$string['noresults'] = 'No votes have been submitted yet.';
$string['notavailable'] = 'Not available';
$string['notifyparticipants'] = 'Send confirmation notification to participants';
$string['notvoted'] = 'Not voted';
$string['open'] = 'Open';
$string['overview:actionview'] = 'View poll';
$string['overview:actionvote'] = 'Vote now';
$string['overview:closed'] = 'Closed';
$string['overview:confirmed'] = 'Confirmed';
$string['overview:open'] = 'Open';
$string['overview:responses'] = 'Responses';
$string['overview:status'] = 'Status';
$string['overview:votes'] = '{$a->voted} / {$a->total}';
$string['page-mod-praisonslotpoll-x'] = 'Any PraisonAI Slot Poll module page';
$string['participant'] = 'Participant';
$string['participants'] = 'Participants';
$string['pluginadministration'] = 'PraisonAI Slot Poll administration';
$string['pluginname'] = 'PraisonAI Slot Poll';
$string['pollclosed'] = 'Voting is closed for this poll.';
$string['pollname'] = 'Poll name';
$string['pollnotconfirmed'] = 'No time slot has been confirmed for this poll yet.';
$string['pollreopened'] = 'The poll has been reopened for voting.';
$string['pollsettings'] = 'Poll settings';
$string['pollstatus'] = 'Status';
$string['pollsummary'] = 'Poll summary';
$string['praisonslotpoll:addinstance'] = 'Add a new PraisonAI Slot Poll';
$string['praisonslotpoll:confirm'] = 'Confirm or reopen a winning time slot';
$string['praisonslotpoll:export'] = 'Export slot poll availability results';
$string['praisonslotpoll:view'] = 'View PraisonAI Slot Poll';
$string['praisonslotpoll:viewreport'] = 'View participant availability report';
$string['praisonslotpoll:vote'] = 'Submit availability votes in a slot poll';
$string['privacy:metadata:praisonslotpoll'] = 'Information about who confirmed a winning slot for a poll.';
$string['privacy:metadata:praisonslotpoll:confirmedby'] = 'The ID of the user who confirmed the winning time slot.';
$string['privacy:metadata:praisonslotpoll:confirmnote'] = 'The optional note entered by the user when confirming the time slot.';
$string['privacy:metadata:praisonslotpoll:timeconfirmed'] = 'The timestamp when the time slot was confirmed.';
$string['privacy:metadata:praisonslotpoll_notifs'] = 'Records of slot confirmation notifications sent to users.';
$string['privacy:metadata:praisonslotpoll_notifs:confirmseq'] = 'The confirmation sequence number used for idempotency.';
$string['privacy:metadata:praisonslotpoll_notifs:eventtype'] = 'The notification event type.';
$string['privacy:metadata:praisonslotpoll_notifs:groupid'] = 'The target group ID for the notification.';
$string['privacy:metadata:praisonslotpoll_notifs:optionid'] = 'The ID of the confirmed time slot.';
$string['privacy:metadata:praisonslotpoll_notifs:pollid'] = 'The ID of the slot poll activity.';
$string['privacy:metadata:praisonslotpoll_notifs:sentby'] = 'The ID of the user who triggered the notification.';
$string['privacy:metadata:praisonslotpoll_notifs:timesent'] = 'The timestamp when the notification was sent.';
$string['privacy:metadata:praisonslotpoll_notifs:userid'] = 'The ID of the recipient user.';
$string['privacy:metadata:praisonslotpoll_votes'] = 'Time-slot availability votes cast by users.';
$string['privacy:metadata:praisonslotpoll_votes:groupid'] = 'The group ID associated with the vote.';
$string['privacy:metadata:praisonslotpoll_votes:optionid'] = 'The ID of the voted time slot option.';
$string['privacy:metadata:praisonslotpoll_votes:pollid'] = 'The ID of the slot poll activity.';
$string['privacy:metadata:praisonslotpoll_votes:timecreated'] = 'The timestamp when the vote was created.';
$string['privacy:metadata:praisonslotpoll_votes:timemodified'] = 'The timestamp when the vote was last modified.';
$string['privacy:metadata:praisonslotpoll_votes:userid'] = 'The ID of the user who cast the vote.';
$string['privacy:path:notifs'] = 'Confirmation notifications';
$string['privacy:path:votes'] = 'Slot poll votes';
$string['publishnames'] = 'Show voter names in results';
$string['publishnames_help'] = 'If enabled, participants who can view results will also see who voted for each slot. Teachers with the view report capability can always view voter names.';
$string['removeslot'] = 'Remove this time slot';
$string['reopen'] = 'Reopen poll';
$string['reopenconfirm'] = 'Reopening this poll clears the confirmed slot and removes its linked calendar event. Continue?';
$string['reopenmodalbody'] = 'Reopening this poll will clear the confirmed slot and remove its linked calendar event. Participants will be able to vote again if the close date has not passed.';
$string['reopenmodaltitle'] = 'Reopen slot poll';
$string['reopenpoll'] = 'Reopen poll';
$string['reopenpolldesc'] = 'Clear the confirmed time slot, remove the linked calendar event, and reopen voting.';
$string['reopenpollheading'] = 'Reopen poll';
$string['report'] = 'Availability report';
$string['reportsummary'] = 'Availability report summary';
$string['resetvotes'] = 'Delete all slot poll votes, notifications, and confirmations';
$string['respondents'] = 'Respondents';
$string['respondentscount'] = '{$a} respondents';
$string['results'] = 'Results';
$string['resultshidden'] = 'Results are not currently visible.';
$string['retractconfirmbody'] = 'Are you sure you want to retract all of your selected time slots?';
$string['retractconfirmtitle'] = 'Retract votes';
$string['retractvote'] = 'Retract my votes';
$string['retractvotes'] = 'Retract my votes';
$string['retractvotesconfirm'] = 'Are you sure you want to clear all of your selected time slots?';
$string['savevotes'] = 'Save my availability';
$string['search:activity'] = 'PraisonAI Slot Poll - activity information';
$string['selectedslotscount'] = '{count} slot(s) selected';
$string['selectslot'] = 'Select your preferred time slot';
$string['selectslotconfirm'] = 'Select time slot to confirm';
$string['selectslots'] = 'Select all time slots that work for you';
$string['showresults'] = 'Show results to participants';
$string['showresults:afterclose'] = 'Show results only after the poll closes or is confirmed';
$string['showresults:aftervote'] = 'Show results after participant votes';
$string['showresults:always'] = 'Always show results';
$string['showresults:never'] = 'Do not show results to participants';
$string['showresults_help'] = 'Controls when participants without the view report capability can see vote tallies.';
$string['slotconfirmed'] = 'The selected time slot has been confirmed.';
$string['slotend'] = 'End time';
$string['slotfull'] = 'This slot is full';
$string['slotlabel'] = 'Label (optional)';
$string['slotlocation'] = 'Location (optional)';
$string['slotmaxvotes'] = 'Slot capacity (0 = default)';
$string['slotno'] = 'Time slot {no}';
$string['slots'] = 'Time slots';
$string['slotstart'] = 'Start time';
$string['spacesremaining'] = '{$a} remaining';
$string['spotsremaining'] = '{$a->remaining} of {$a->max} spots remaining';
$string['status'] = 'Status';
$string['status:closed'] = 'Closed';
$string['status:confirmed'] = 'Confirmed';
$string['status:notvoted'] = 'Not voted';
$string['status:open'] = 'Open';
$string['status:voted'] = 'Voted';
$string['statusclosed'] = 'Closed';
$string['statusconfirmed'] = 'Confirmed';
$string['statusopen'] = 'Open';
$string['statusscheduled'] = 'Scheduled';
$string['submitvote'] = 'Submit availability';
$string['timeslots'] = 'Candidate time slots';
$string['timezonehint'] = 'All times are shown in your timezone ({$a}).';
$string['totalrespondents'] = 'Total respondents';
$string['totalvoters'] = 'Total respondents';
$string['totalvotes'] = 'Total votes';
$string['unlimited'] = 'Unlimited';
$string['updatevote'] = 'Update my availability';
$string['updatevotes'] = 'Update my availability';
$string['viewpoll'] = 'View slot poll';
$string['viewreport'] = 'View report';
$string['vote'] = 'Vote';
$string['votecount'] = '{$a} votes';
$string['votecountplural'] = '{$a} votes';
$string['votecountsingle'] = '{$a} vote';
$string['voted'] = 'Voted';
$string['voteretracted'] = 'Your votes have been retracted.';
$string['voters'] = 'Voters';
$string['votes'] = 'Votes';
$string['votesaved'] = 'Your availability has been saved.';
$string['votesretracted'] = 'Your votes have been retracted.';
$string['votessaved'] = 'Your availability has been saved.';
$string['votingclosed'] = 'Voting closed';
$string['yourresponse'] = 'Your response';
$string['yourtimezone'] = 'Timezone';
$string['yourvote'] = 'Selected';
