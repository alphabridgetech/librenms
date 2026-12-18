<?php

/**
 * LibreNMS
 *
 *   This file is part of LibreNMS
 *
 * @author     LibreNMS Contributors <librenms-project@google.groups.com>
 * @copyright  (C) 2006 - 2012 Adam Armstrong (as Observium)
 * @copyright  (C) 2013 LibreNMS Group
 */

use App\Facades\LibrenmsConfig;
use App\Facades\PortCache;
use App\Models\Bill;
use App\Models\Device;
use App\Models\Port;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Enum\ImageFormat;

function bill_permitted($bill_id)
{
    if (Gate::allows('viewAll', Bill::class)) {
        return true;
    }

    return Permissions::canAccessBill($bill_id, Auth::id());
}

function port_permitted($port_id, $device_id = null)
{
    if (Gate::allows('viewAll', Port::class)) {
        return true;
    }

    if (! is_numeric($device_id)) {
        $device_id = PortCache::get((int) $port_id)?->device_id;
    }

    if (device_permitted($device_id)) {
        return true;
    }

    return Permissions::canAccessPort($port_id, Auth::id());
}

function device_permitted($device_id)
{
    if (Gate::allows('viewAll', Device::class)) {
        return true;
    }

    return Permissions::canAccessDevice($device_id, Auth::id());
}

/**
 * Create image to output text instead of a graph.
 *
 * @param  string  $text
 * @param  int[]  $color
 */
function graph_error($text, $short = null, $color = [128, 0, 0]): void
{
    header('Content-Type: ' . ImageFormat::forGraph()->mediaType());
    echo LibreNMS\Util\Graph::error($text, $short, 300, null, $color);
}

function print_optionbar_start($height = 0, $width = 0, $marginbottom = 5)
{
    echo '
        <div class="panel panel-default">
        <div class="panel-heading">
        ';
}//end print_optionbar_start()

function print_optionbar_end()
{
    echo '
        </div>
        </div>
        ';
}//end print_optionbar_end()

function generate_ap_link($args, $text = null, $type = null)
{
    $args = cleanPort($args);
    if (! $text) {
        $text = Rewrite::normalizeIfName($args['label']);
    }

    if ($type) {
        $args['graph_type'] = $type;
    }

    $args['graph_type'] ??= 'port_bits';

    if (! isset($args['hostname'])) {
        $args = array_merge($args, device_by_id_cache($args['device_id']));
    }

    $content = '<div class=list-large>' . $args['text'] . ' - ' . Rewrite::normalizeIfName($args['label']) . '</div>';
    if ($args['ifAlias']) {
        $content .= LibreNMS\Util\Clean::html($args['ifAlias'], []) . '<br />';
    }

    $content .= "<div style=\'width: 850px\'>";
    $graph_array = [];
    $graph_array['type'] = $args['graph_type'];
    $graph_array['legend'] = 'yes';
    $graph_array['height'] = '100';
    $graph_array['width'] = '340';
    $graph_array['to'] = LibrenmsConfig::get('time.now');
    $graph_array['from'] = LibrenmsConfig::get('time.day');
    $graph_array['id'] = $args['accesspoint_id'];
    $content .= Url::graphTag($graph_array);
    $graph_array['from'] = LibrenmsConfig::get('time.week');
    $content .= Url::graphTag($graph_array);
    $graph_array['from'] = LibrenmsConfig::get('time.month');
    $content .= Url::graphTag($graph_array);
    $graph_array['from'] = LibrenmsConfig::get('time.year');
    $content .= Url::graphTag($graph_array);
    $content .= '</div>';

    $url = generate_ap_url($args);
    if (port_permitted($args['interface_id'], $args['device_id'])) {
        return Url::overlibLink($url, $text, $content);
    } else {
        return Rewrite::normalizeIfName($text);
    }
}//end generate_ap_link()

function generate_ap_url($ap, $vars = [])
{
    return Url::generate(['page' => 'device', 'device' => $ap['device_id'], 'tab' => 'accesspoints', 'ap' => $ap['accesspoint_id']], $vars);
}//end generate_ap_url()

function generate_pagination($count, $limit, $page, $links = 2)
{
    $end_page = ceil($count / $limit);
    $start = (($page - $links) > 0) ? ($page - $links) : 1;
    $end = (($page + $links) < $end_page) ? ($page + $links) : $end_page;
    $return = '<ul class="pagination">';
    $link_class = ($page == 1) ? 'disabled' : '';
    $return .= "<li><a href='' onClick='changePage(1,event);'>&laquo;</a></li>";
    $return .= "<li class='$link_class'><a href='' onClick='changePage($page - 1,event);'>&lt;</a></li>";

    if ($start > 1) {
        $return .= "<li><a href='' onClick='changePage(1,event);'>1</a></li>";
        $return .= "<li class='disabled'><span>...</span></li>";
    }

    for ($x = $start; $x <= $end; $x++) {
        $link_class = ($page == $x) ? 'active' : '';
        $return .= "<li class='$link_class'><a href='' onClick='changePage($x,event);'>$x </a></li>";
    }

    if ($end < $end_page) {
        $return .= "<li class='disabled'><span>...</span></li>";
        $return .= "<li><a href='' onClick='changePage($end_page,event);'>$end_page</a></li>";
    }

    $link_class = ($page == $end_page) ? 'disabled' : '';
    $return .= "<li class='$link_class'><a href='' onClick='changePage($page + 1,event);'>&gt;</a></li>";
    $return .= "<li class='$link_class'><a href='' onClick='changePage($end_page,event);'>&raquo;</a></li>";
    $return .= '</ul>';

    return $return;
}//end generate_pagination()

function get_url()
{
    // http://stackoverflow.com/questions/2820723/how-to-get-base-url-with-php
    // http://stackoverflow.com/users/184600/ma%C4%8Dek
    return sprintf(
        '%s://%s%s',
        isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off' ? 'https' : 'http',
        $_SERVER['SERVER_NAME'],
        $_SERVER['REQUEST_URI']
    );
}//end get_url()

function alert_details($details)
{
    if (is_string($details)) {
        $details = json_decode(gzuncompress($details), true);
    } elseif (! is_array($details)) {
        $details = [];
    }

    $max_row_length = 0;
    $all_fault_detail = '';

    // Check if we have a diff (alert status changed, worse and better)
    if (isset($details['diff'])) {
        // Add a "title" for the modifications
        $all_fault_detail .= '<b>Changes:</b><br>';

        // Check if we have added
        if (isset($details['diff']['added'])) {
            foreach (array_values($details['diff']['added'] ?? []) as $oa => $tmp_alerts_added) {
                $fault_detail = format_alert_details($oa, $tmp_alerts_added, 'Added');
                $max_row_length = strlen(strip_tags((string) $fault_detail)) > $max_row_length ? strlen(strip_tags((string) $fault_detail)) : $max_row_length;
                $all_fault_detail .= $fault_detail;
            }//end foreach
        }

        // Check if we have resolved
        if (isset($details['diff']['resolved'])) {
            foreach (array_values($details['diff']['resolved'] ?? []) as $or => $tmp_alerts_resolved) {
                $fault_detail = format_alert_details($or, $tmp_alerts_resolved, 'Resolved');
                $max_row_length = strlen(strip_tags((string) $fault_detail)) > $max_row_length ? strlen(strip_tags((string) $fault_detail)) : $max_row_length;
                $all_fault_detail .= $fault_detail;
            }//end foreach
        }

        // Add a "title" for the complete list
        $all_fault_detail .= '<br><b>All currently down items:</b><br>';
    }

    foreach ($details['rule'] ?? [] as $o => $tmp_alerts_rule) {
        $fault_detail = format_alert_details($o, $tmp_alerts_rule);
        $max_row_length = strlen(strip_tags((string) $fault_detail)) > $max_row_length ? strlen(strip_tags((string) $fault_detail)) : $max_row_length;
        $all_fault_detail .= $fault_detail;
    }//end foreach

    return [$all_fault_detail, $max_row_length];
}//end alert_details()

/**
 * generate_port_link() returns an <a> tag whose own CSS class
 * (interface-updown/interface-upup, set by ifclass()) already carries a
 * `color` rule applied directly to that element - wrapping it in a colored
 * <span> has no effect, since an element's own explicit color always wins
 * over an inherited one regardless of the ancestor's specificity. Putting
 * the color inline on the <a> itself (inserted right after the opening
 * tag) is the only way to actually override it, so callers that want a
 * specific down/up color for the port name itself go through this.
 */
function colored_port_link($port, $color)
{
    $link = generate_port_link($port);

    return preg_replace('/^<a /', '<a style="color: ' . $color . ' !important;" ', $link, 1);
}

/**
 * Build a "which port(s) are down right now, and since when?" section to
 * prepend to the existing (hidden-by-default, "+"-toggle) incident detail
 * block on the alerts list - NOT a new column, just makes that same
 * existing expand view identify a single newly-down port at a glance
 * instead of only ever showing the full "All currently down items" list.
 *
 * Deliberately does not rely on the alert_log entry's own diff.added -
 * RunAlerts/AlertRules only compute that some of the time (it can end up
 * missing even when the port set genuinely changed), so instead every
 * port_id captured in the rule[] snapshot is looked up live against
 * ports/devices and given its own down-since time, computed the same way
 * the Ports page already does it (device uptime minus ifLastChange, see
 * app/Http/Controllers/Table/PortsController.php). A port that only just
 * went down stands out with a much more recent timestamp than ports that
 * were already down before it - no separate "added" tracking needed.
 */
function alert_live_port_status($details)
{
    if (is_string($details)) {
        $details = json_decode(gzuncompress($details), true);
    } elseif (! is_array($details)) {
        $details = [];
    }

    $port_ids = [];
    foreach ($details['rule'] ?? [] as $tmp_alerts) {
        if (isset($tmp_alerts['port_id'])) {
            $port_ids[$tmp_alerts['port_id']] = true;
        }
    }

    if (empty($port_ids)) {
        return '';
    }

    $live_ports = \App\Models\Port::whereIn('port_id', array_keys($port_ids))
        ->with('device:device_id,uptime')
        ->get(['port_id', 'device_id', 'ifIndex', 'ifName', 'ifDescr', 'ifAlias', 'ifOperStatus', 'ifAdminStatus', 'ifLastChange']);

    $entries = [];
    foreach ($live_ports as $port) {
        // Only show a genuine fault: admin up but operationally down. Skip
        // ports that have since recovered (stale snapshot), AND ports that
        // are administratively shut down on purpose (ifAdminStatus=down) -
        // those aren't an outage, just an intentionally-disabled port, and
        // shouldn't clutter this "what's actually wrong right now" list.
        if ($port->ifAdminStatus !== 'up' || $port->ifOperStatus !== 'down') {
            continue;
        }

        $port_array = cleanPort($port->toArray());
        // Same per-line "Port Down" badge used on /alert-log's port
        // transition summary, instead of a single heading above the list.
        $line = '<span class="label label-danger" style="margin-right: 5px;">' . __('Port Down') . '</span> ';
        $line .= colored_port_link($port_array, '#d9534f');

        // Track how long this port has been down (in seconds) so the list
        // can be sorted newest-down-first below - defaults to "forever"
        // (sorts last) when it can't be determined.
        $seconds_down = PHP_INT_MAX;
        $device_uptime = $port->device->uptime ?? null;
        if ($device_uptime && $port->ifLastChange !== null) {
            $computed = $device_uptime - ($port->ifLastChange / 100);
            if ($computed >= 0) {
                $seconds_down = $computed;
                $down_since = now()->subSeconds((int) round($computed))->format('Y-m-d H:i:s');
                $line .= ' <span class="text-muted">(down since ' . htmlspecialchars($down_since) . ')</span>';
            }
        }

        $entries[] = ['seconds_down' => $seconds_down, 'line' => $line];
    }

    if (empty($entries)) {
        return '';
    }

    // Most-recently-down port first, so a single new failure is
    // immediately visible at the top instead of buried alphabetically
    // among ports that have been down for a while.
    usort($entries, fn ($a, $b) => $a['seconds_down'] <=> $b['seconds_down']);

    // Only show what just went down (same ~1 poll cycle as the newest
    // entry), not every other port still down on the device - those are
    // separate, already-notified events and belong on the dedicated
    // /port-status-alerts page instead of being re-listed here every time
    // a sibling port changes. Matches how /alert-log's port transition
    // summary only ever describes what changed in that one history row.
    $newest_seconds_down = $entries[0]['seconds_down'];
    $group_window = 300; // seconds
    $newly_down = array_filter($entries, fn ($e) => $e['seconds_down'] - $newest_seconds_down <= $group_window);

    return implode('<br>', array_column($newly_down, 'line')) . '<br><br>';
}//end alert_live_port_status()

/**
 * Build a "port(s) went down / came back up" summary for ONE historical
 * alert_log row, for the Alert Log (/alert-log) page - a history of past
 * events, unlike /alerts which only ever shows the CURRENT state of active
 * alerts. A live ports/devices lookup (as alert_live_port_status() does)
 * would be wrong here: an old row's ports may well be up again by now,
 * which isn't what a past history entry is describing.
 *
 * Instead this compares the row's own stored port snapshot ('rule')
 * against the immediately-preceding alert_log row for the same
 * device+rule, purely from the two stored snapshots - added ports (in
 * this row, not the previous one) "went down", removed ports (in the
 * previous row, not this one) "came back up". This mirrors what
 * AlertRules.php's own diff.added/diff.resolved is meant to capture, but
 * computed independently at display time since that stored diff isn't
 * always present (see alert_live_port_status() above for the same gap on
 * /alerts).
 *
 * $time_logged (this alert_log row's own time_logged) is stamped on every
 * port line - every port in a given transition changed at the same time
 * (they're all part of the same historical event), unlike
 * alert_live_port_status()'s per-port down-since on /alerts.
 */
function alert_log_port_transition($current_details, $previous_details, $time_logged = null)
{
    $decode = function ($details) {
        if (is_string($details)) {
            return json_decode(gzuncompress($details), true) ?: [];
        }

        return is_array($details) ? $details : [];
    };

    $current = $decode($current_details);
    $previous = $decode($previous_details);

    $index_by_port_id = function ($details) {
        $ports = [];
        foreach ($details['rule'] ?? [] as $item) {
            if (isset($item['port_id'])) {
                $ports[$item['port_id']] = $item;
            }
        }

        return $ports;
    };

    $current_ports = $index_by_port_id($current);
    $previous_ports = $index_by_port_id($previous);

    if (empty($current_ports) && empty($previous_ports)) {
        return '';
    }

    $went_down = array_diff_key($current_ports, $previous_ports);
    $came_up = array_diff_key($previous_ports, $current_ports);

    if (empty($went_down) && empty($came_up)) {
        return '';
    }

    // A rule like "Interface Down (Physical or Admin)" typically also
    // requires devices.status = 1, so it stops matching ANY port on a
    // device the instant that device itself goes unreachable - not
    // because the ports recovered, but because the whole device dropped
    // out of the query. That shows up here as every previously-down port
    // vanishing from the result at once, which would otherwise get
    // rendered as a mass "came back up" - actively misleading, since we
    // have no real information about those ports while the device can't
    // be reached at all. Detect that case and relabel it "Unknown"
    // instead of claiming a recovery we can't actually confirm.
    $came_up_unreachable = false;
    if (! empty($came_up) && empty($current_ports)) {
        $sample = reset($came_up);
        $device_id = $sample['device_id'] ?? null;
        if ($device_id) {
            $device = DeviceCache::get((int) $device_id);
            if ($device->exists && ! $device->status) {
                $came_up_unreachable = true;
            }
        }
    }

    // Same "Port Up"/"Port Down" badge already used per-entry in
    // format_alert_details(), so each line here is tagged the same way
    // instead of relying solely on the section heading above it.
    $render = function ($items, $time_word, $badge_label, $badge_class, $text_color) use ($time_logged) {
        $lines = [];
        foreach ($items as $item) {
            $line = '<span class="label ' . $badge_class . '" style="margin-right: 5px;">' . $badge_label . '</span> ';
            $line .= colored_port_link(cleanPort($item), $text_color);
            if ($time_logged) {
                $line .= ' <span class="text-muted">(' . $time_word . ' ' . htmlspecialchars($time_logged) . ')</span>';
            }
            $lines[] = $line;
        }

        // Same visual gap after the first entry used on /alerts, separating
        // it from the rest of the list once there's more than one port.
        return count($lines) > 1
            ? $lines[0] . '<br><br>' . implode('<br>', array_slice($lines, 1))
            : $lines[0];
    };

    // No separate "Went down:"/"Came back up:" heading above these - the
    // per-line "Port Down"/"Port Up" badge already says which is which.
    $sections = [];
    if (! empty($went_down)) {
        $sections[] = $render($went_down, __('down since'), __('Port Down'), 'label-danger', '#d9534f');
    }
    if (! empty($came_up)) {
        $sections[] = $came_up_unreachable
            ? $render($came_up, __('device unreachable since'), __('Unknown'), 'label-warning', '#8a6d3b')
            : $render($came_up, __('up since'), __('Port Up'), 'label-success', '#337ab7');
    }

    return implode('<br><br>', $sections) . '<br><br>';
}//end alert_log_port_transition()

function format_alert_details($alert_idx, $tmp_alerts, $type_info = null)
{
    $fault_detail = '';
    $fallback = true;
    if ($type_info) {
        if ($type_info === 'Added') {
            $fault_detail .= '<span class="label label-danger" style="margin-right: 5px;">Port Down</span> ';
        } elseif ($type_info === 'Resolved') {
            $fault_detail .= '<span class="label label-success" style="margin-right: 5px;">Port Up</span> ';
        } else {
            $fault_detail .= '<span class="label label-default" style="margin-right: 5px;">' . $type_info . '</span> ';
        }
    }
    $fault_detail .= '#' . ($alert_idx + 1) . ':&nbsp;';
    if (isset($tmp_alerts['bill_id'])) {
        $fault_detail .= '<a href="' . route('bill.show', $tmp_alerts['bill_id']) . '">' . e($tmp_alerts['bill_name']) . '</a>;&nbsp;';
        $fallback = false;
    }

    if (isset($tmp_alerts['port_id'])) {
        $tmp_alerts = cleanPort($tmp_alerts);
        if (! empty($tmp_alerts['isisISAdjState'])) {
            $fault_detail .= 'Adjacent ' . e($tmp_alerts['isisISAdjIPAddrAddress']);
            $port = Port::find($tmp_alerts['port_id']);
            $fault_detail .= ', Interface ' . Url::portLink($port);
        } else {
            $tmp_alerts = cleanPort($tmp_alerts);
            $fault_detail .= generate_port_link($tmp_alerts) . ';&nbsp;';
        }
        if ((isset($tmp_alerts['ifDescr'])) && (isset($tmp_alerts['ifAlias'])) && ($tmp_alerts['ifDescr'] != $tmp_alerts['ifAlias'])) {
            // Display Alias in parentheses for better readability
            $fault_detail .= ' (' . $tmp_alerts['ifAlias'] . ')';
            unset($tmp_alerts['label']);
        }
        $fallback = false;
    }

    if (isset($tmp_alerts['accesspoint_id'])) {
        $fault_detail .= generate_ap_link($tmp_alerts, $tmp_alerts['name']) . ';&nbsp;';
        $fallback = false;
    }

    if (isset($tmp_alerts['sensor_id'])) {
        $sensor = new Sensor($tmp_alerts);
        $sensor->sensor_id = $tmp_alerts['sensor_id'];
        if ($sensor->sensor_class == 'state') {
            // Give more details for a state (textual form)
            $details = 'State: ' . e($sensor->state_descr ?? '') . ' (numerical ' . $sensor->sensor_current . ')<br>  ';
        } else {
            // Other sensors
            $details = 'Value: ' . $sensor->sensor_current . ' (' . $sensor->classDescr() . ')<br>  ';
        }

        $details .= collect([
            'low' => $sensor->sensor_limit_low,
            'low_warn' => $sensor->sensor_limit_low_warn,
            'high_warn' => $sensor->sensor_limit_warn,
            'high' => $sensor->sensor_limit,
        ])->filter()
          ->map(fn ($value, $key) => "$key: $value")
          ->implode(', ');

        $fault_detail .= Url::sensorLink($sensor, $tmp_alerts['name'] ?? null) . ';&nbsp; <br>' . $details;
        $fallback = false;
    }

    if (isset($tmp_alerts['service_id'])) {
        $fault_detail .= "Service: <a href='" .
            Url::generate([
                'page' => 'device',
                'device' => $tmp_alerts['device_id'],
                'tab' => 'services',
                'view' => 'detail',
            ]) .
            "'>" . e($tmp_alerts['service_name'] ?? '') . ' (' . e($tmp_alerts['service_type']) . ')' . '</a>';
        $fault_detail .= 'Service Host: ' . ($tmp_alerts['service_ip'] != '' ? e($tmp_alerts['service_ip']) : DeviceCache::get($tmp_alerts['device_id'])->displayName()) . ',<br>';
        $fault_detail .= ($tmp_alerts['service_desc'] != '') ? ('Description: ' . e($tmp_alerts['service_desc']) . ',<br>') : '';
        $fault_detail .= ($tmp_alerts['service_param'] != '') ? ('Param: ' . e($tmp_alerts['service_param']) . ',<br>') : '';
        $fault_detail .= 'Msg: ' . e($tmp_alerts['service_message']);
        $fallback = false;
    }

    if (isset($tmp_alerts['bgpPeer_id'])) {
        // If we have a bgpPeer_id, we format the data accordingly
        $fault_detail .= "BGP peer <a href='" .
            Url::generate([
                'page' => 'device',
                'device' => $tmp_alerts['device_id'],
                'tab' => 'routing',
                'proto' => 'bgp',
            ]) .
            "'>" . e($tmp_alerts['bgpPeerIdentifier']) . '</a>';
        $fault_detail .= ', Desc ' . e($tmp_alerts['bgpPeerDescr'] ?? '');
        $fault_detail .= ', AS' . e($tmp_alerts['bgpPeerRemoteAs']);
        $fault_detail .= ', State ' . e($tmp_alerts['bgpPeerState']);
        $fallback = false;
    }

    if (isset($tmp_alerts['mempool_id'])) {
        // If we have a mempool_id, we format the data accordingly
        $fault_detail .= "MemoryPool <a href='" .
            Url::generate([
                'page' => 'graphs',
                'id' => $tmp_alerts['mempool_id'],
                'type' => 'mempool_usage',
            ]) .
            "'>" . e($tmp_alerts['mempool_descr'] ?? 'link') . '</a>';
        $fault_detail .= '<br> &nbsp; &nbsp; &nbsp; Usage ' . $tmp_alerts['mempool_perc'] . '%, &nbsp; Free ' . Number::formatSi($tmp_alerts['mempool_free']) . ',&nbsp; Size ' . Number::formatSi($tmp_alerts['mempool_total']);
        $fallback = false;
    }

    if ($tmp_alerts['type'] && isset($tmp_alerts['label'])) {
        $fault_detail .= ' ' . e($tmp_alerts['type']) . ' - ' . e($tmp_alerts['label']);
        if (! empty($tmp_alerts['error'])) {
            $fault_detail .= ' - ' . e($tmp_alerts['error']);
        }
        $fault_detail .= ';&nbsp;';

        $fallback = false;
    }

    if (in_array('app_id', array_keys($tmp_alerts))) {
        $fault_detail .= "<a href='" .
            Url::generate([
                'page' => 'device',
                'device' => $tmp_alerts['device_id'],
                'tab' => 'apps',
                'app' => $tmp_alerts['app_type'],
            ]) . "'>";
        $fault_detail .= e($tmp_alerts['app_type']);
        $fault_detail .= '</a>';

        if ($tmp_alerts['app_status']) {
            $fault_detail .= ' => ' . e($tmp_alerts['app_status']);
        }
        if (isset($tmp_alerts['metric']) && $tmp_alerts['metric'] && isset($tmp_alerts['value']) && $tmp_alerts['value']) {
            $fault_detail .= ' : ' . e($tmp_alerts['metric']) . ' => ' . e($tmp_alerts['value']);
        }
        $fallback = false;
    }

    if ($fallback === true) {
        $fault_detail_data = [];
        foreach ($tmp_alerts as $k => $v) {
            if (in_array($k, ['device_id', 'sysObjectID', 'sysDescr', 'location_id'])) {
                continue;
            }
            if (! empty($v) && Str::contains($k, ['id', 'desc', 'msg', 'last'], ignoreCase: true)) {
                $fault_detail_data[] = "$k => '$v'";
            }
        }
        $fault_detail .= count($fault_detail_data) ? implode('<br>&nbsp;&nbsp;&nbsp', $fault_detail_data) : '';

        $fault_detail = rtrim($fault_detail, ', ');
    }

    $fault_detail .= '<br>';

    return $fault_detail;
}

/**
 * Return the rows from 'ports' for all ports of a certain type as parsed by ports.description_parser.
 * One or an array of strings can be provided as an argument; if an array is passed, all ports matching
 * any of the types in the array are returned.
 *
 * @param  $types  mixed String or strings matching 'port_descr_type's.
 * @return array Rows from the ports table for matching ports.
 */
function get_ports_from_type($given_types)
{
    // Make the arg an array if it isn't, so subsequent steps only have to handle arrays.
    if (! is_array($given_types)) {
        $given_types = [$given_types];
    }

    // Check the config for a '_descr' entry for each argument. This is how a 'custom_descr' entry can
    //  be key/valued to some other string that's actually searched for in the DB. Merge or append the
    //  configured value if it's an array or a string. Or append the argument itself if there's no matching
    //  entry in config.
    $search_types = [];
    foreach ($given_types as $type) {
        if (LibrenmsConfig::has($type . '_descr')) {
            $type_descr = LibrenmsConfig::get($type . '_descr');
            if (is_array($type_descr)) {
                $search_types = array_merge($search_types, $type_descr);
            } else {
                $search_types[] = $type_descr;
            }
        } else {
            $search_types[] = $type;
        }
    }

    // Using the full list of strings to search the DB for, build the 'where' portion of a query that
    //  compares 'port_descr_type' with entry in the list. Also, since '@' is the convential wildcard,
    //  replace it with '%' so it functions as a wildcard in the SQL query.
    $type_where = ' (';
    $or = '';
    $type_param = [];

    foreach ($search_types as $type) {
        if (! empty($type)) {
            $type = strtr($type, '@', '%');
            $type_where .= " $or `port_descr_type` LIKE ?";
            $or = 'OR';
            $type_param[] = $type;
        }
    }
    $type_where .= ') ';

    // Run the query with the generated 'where' and necessary parameters, and send it back.
    $ports = dbFetchRows("SELECT * FROM `ports` as I, `devices` AS D WHERE $type_where AND I.device_id = D.device_id ORDER BY I.ifAlias", $type_param);

    return $ports;
}

/**
 * Return stacked graphs information
 *
 * @param  string  $transparency  value of desired transparency applied to rrdtool options (values 01 - 99)
 * @return array containing transparency and stacked setup
 */
function generate_stacked_graphs($force_stack = false, $transparency = '88'): array
{
    if (! LibrenmsConfig::get('graphs.split_axis', true) || $force_stack == true) {
        return ['transparency' => $transparency, 'stacked' => '1'];
    }

    return ['transparency' => '', 'stacked' => '-1'];
}
