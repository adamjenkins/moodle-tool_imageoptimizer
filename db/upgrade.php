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
 * Upgrade steps for tool_imageoptimizer.
 *
 * @package    tool_imageoptimizer
 * @copyright  2026 Olivier Bado-Faustin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade function for tool_imageoptimizer.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_tool_imageoptimizer_upgrade($oldversion) {
    global $DB;

    require_once(__DIR__ . '/upgradelib.php');

    $dbman = $DB->get_manager();

    if ($oldversion < 2026100400) {
        // Store the file owner on the tracking row itself, so privacy requests
        // still reach the row after the underlying file has been deleted.
        $table = new xmldb_table('tool_imageoptimizer_files');

        $field = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'itemid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Remove rows whose file is already gone, then fill in the owner of the rest.
        tool_imageoptimizer_upgrade_backfill_userids();

        upgrade_plugin_savepoint(true, 2026100400, 'tool', 'imageoptimizer');
    }

    if ($oldversion < 2026121100) {
        // Per-course opt-out, set by teachers.
        $table = new xmldb_table('tool_imageoptimizer_course');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('optout', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN_UNIQUE, ['courseid'], 'course', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121100, 'tool', 'imageoptimizer');
    }

    if ($oldversion < 2026121500) {
        // Store the bytes saved on each row and index it and the processing time,
        // so the reports sort and page on an index instead of scanning the table.
        $table = new xmldb_table('tool_imageoptimizer_files');

        $field = new xmldb_field('savedbytes', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timeprocessed');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // One statement for the whole table; rows that did not shrink keep 0.
        $DB->execute(
            "UPDATE {tool_imageoptimizer_files}
                SET savedbytes = originalsize - optimizedsize
              WHERE originalsize > optimizedsize"
        );

        foreach (['timeprocessed', 'savedbytes'] as $name) {
            $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, [$name]);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        upgrade_plugin_savepoint(true, 2026121500, 'tool', 'imageoptimizer');
    }

    if ($oldversion < 2026121800) {
        $table = new xmldb_table('tool_imageoptimizer_files');
        $field = new xmldb_field('originalhash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'pathnamehash');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('optimizedhash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'originalhash');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121800, 'tool', 'imageoptimizer');
    }

    if ($oldversion < 2026121801) {
        $table = new xmldb_table('tool_imageoptimizer_course');
        $field = new xmldb_field('enabled', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'optout');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('sourceformats', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'enabled');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121801, 'tool', 'imageoptimizer');
    }

    return true;
}
