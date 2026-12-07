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
 * Install script for block_mastermind_assistant
 *
 * @package    block_mastermind_assistant
 * @copyright  2026 The Namers <info@mastermindassistant.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Post-installation script for the block.
 * Creates a sticky block instance so the block appears site-wide automatically.
 */
function xmldb_block_mastermind_assistant_install() {
    global $DB, $CFG;

    // Create sticky block instance so the block appears on all pages automatically.
    $existing = $DB->get_record('block_instances', [
        'blockname' => 'mastermind_assistant',
        'showinsubcontexts' => 1,
    ]);

    if (!$existing) {
        $blockinstance = new stdClass();
        $blockinstance->blockname = 'mastermind_assistant';
        $blockinstance->parentcontextid = SYSCONTEXTID;
        $blockinstance->showinsubcontexts = 1;
        $blockinstance->pagetypepattern = '*';
        $blockinstance->subpagepattern = null;
        $blockinstance->defaultregion = 'side-pre';
        $blockinstance->defaultweight = 0;
        $blockinstance->configdata = '';
        $blockinstance->timecreated = time();
        $blockinstance->timemodified = time();

        $DB->insert_record('block_instances', $blockinstance);
    }

    // Best-effort install ping. Used to track total plugin installations across
    // all distribution channels (Moodle.org, direct download, etc.). Failure is
    // intentionally silent — the plugin must install cleanly even when the
    // dashboard is unreachable or the site has no outbound network access.
    if (block_mastermind_assistant_install_ping_allowed()) {
        block_mastermind_assistant_send_install_ping($CFG);
    }

    // Persistent post-install nudge: queue a bell-icon notification for every
    // site admin (delivered on next cron run, since the messaging subsystem
    // isn't fully bootstrapped during the install hook). The yellow admin-page
    // banner is rendered by lib.php until the admin dismisses it. The helper
    // is idempotent — safe on re-runs.
    \block_mastermind_assistant\local\setup_helper::queue_install_notification();

    return true;
}

/**
 * Whether this install may report to the dashboard.
 *
 * Automated test runs (PHPUnit, Behat) install the plugin on every run; they
 * used to ping the live dashboard each time (827 of 945 pings by 2026-12-07,
 * all from www.example.com), drowning the real installs.
 *
 * @return bool
 */
function block_mastermind_assistant_install_ping_allowed(): bool {
    return !((defined('PHPUNIT_TEST') && PHPUNIT_TEST) || defined('BEHAT_SITE_RUNNING'));
}

/**
 * The install ping's payload: the site's address and the plugin version installed.
 *
 * @param object $cfg The Moodle $CFG global.
 * @return array {lms_url: string, plugin_version: string}
 */
function block_mastermind_assistant_install_ping_payload($cfg): array {
    // The version on disk, not a constant: the ping reported 2026041801 for every release.
    $plugin = new stdClass();
    require(__DIR__ . '/../version.php');
    return [
        'lms_url' => (string) ($cfg->wwwroot ?? ''),
        'plugin_version' => (string) ($plugin->version ?? ''),
    ];
}

/**
 * Send a non-blocking install ping to the dashboard.
 *
 * Uses Moodle's curl wrapper with a short connection/response timeout so a
 * slow or unreachable dashboard cannot hold up plugin installation. All
 * exceptions are swallowed: the install must succeed regardless. It goes to
 * the configured dashboard (api_client::get_dashboard_url()), like every
 * other request of the plugin.
 *
 * @param object $cfg The Moodle $CFG global.
 * @return void
 */
function block_mastermind_assistant_send_install_ping($cfg): void {
    global $CFG;

    require_once($CFG->libdir . '/filelib.php');

    try {
        $payload = json_encode(block_mastermind_assistant_install_ping_payload($cfg));

        $curl = new \curl();
        $curl->setHeader('Content-Type: application/json');
        $curl->setopt([
            'CURLOPT_CONNECTTIMEOUT' => 2,
            'CURLOPT_TIMEOUT' => 3,
            'CURLOPT_RETURNTRANSFER' => true,
        ]);
        $curl->post(\block_mastermind_assistant\api_client::get_dashboard_url() . '/api/plugin-install', $payload);
    } catch (\Throwable $e) {
        // Silently ignore — plugin install must never fail because of telemetry.
        debugging('Mastermind install ping failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
}
