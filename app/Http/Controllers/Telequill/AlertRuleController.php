<?php

namespace App\Http\Controllers\Telequill;

use App\Http\Controllers\Controller;
use App\Models\AlertRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telequill alert rule actions: SNMP forwarding toggle and JSON export of selected rules
 */
class AlertRuleController extends Controller
{
    public function toggleSnmp(Request $request, AlertRule $alertRule): JsonResponse
    {
        if ($alertRule->disabled) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot change SNMP forwarding status for a disabled alert rule.',
            ], 422);
        }

        $extra = $alertRule->extra ?? [];
        $current = $extra['snmp_forward'] ?? false;
        $newState = $request->has('state') ? $request->boolean('state') : ! $current;

        $extra['snmp_forward'] = $newState;
        $alertRule->extra = $extra;
        $success = $alertRule->save();

        return response()->json([
            'status' => $success ? 200 : 422,
            'snmp_forward' => $newState,
        ], $success ? 200 : 422);
    }

    /**
     * Export selected alert rules as a downloadable JSON file.
     */
    public function bulkExport(Request $request)
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));

        $rules = AlertRule::whereIn('id', $ids)->orderBy('name')->get();

        $export = $rules->map(function (AlertRule $alertRule) {
            return [
                'name' => $alertRule->name,
                'severity' => $alertRule->severity,
                'disabled' => (bool) $alertRule->disabled,
                'builder' => $alertRule->builder,
                'extra' => $alertRule->extra,
                'proc' => $alertRule->proc,
                'invert_map' => (bool) $alertRule->invert_map,
                'notes' => $alertRule->notes,
            ];
        })->values();

        $filename = 'telequill-alert-rules-' . now()->format('Y-m-d_His') . '.json';

        return response()->json($export, 200, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ], JSON_PRETTY_PRINT);
    }
}
