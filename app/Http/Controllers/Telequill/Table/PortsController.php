<?php

namespace App\Http\Controllers\Telequill\Table;

use App\Http\Controllers\Table\PortsController as LibrenmsPortsController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Telequill ports table: unicast packet total, previous and change columns.
 * TelequillServiceProvider makes the LibreNMS table route use this class.
 */
class PortsController extends LibrenmsPortsController
{
    use AddsTelequillColumns;

    protected function sortFields(Request $request): array
    {
        $fields = $this->insertAfter(parent::sortFields($request), 'ifOutOctets_rate', ['ifInUcastPkts', 'ifInUcastPkts_prev', 'ifInUcastPkts_delta']);

        return $this->insertAfter($fields, 'ifInUcastPkts_rate', ['ifOutUcastPkts', 'ifOutUcastPkts_prev', 'ifOutUcastPkts_delta']);
    }

    public function formatItem(Model $model): array
    {
        $row = $this->insertAfter(parent::formatItem($model), 'ifOutOctets_rate', [
            'ifInUcastPkts' => $model->ifInUcastPkts,
            'ifInUcastPkts_prev' => $model->ifInUcastPkts_prev,
            'ifInUcastPkts_delta' => $model->ifInUcastPkts_delta,
        ]);

        return $this->insertAfter($row, 'ifInUcastPkts_rate', [
            'ifOutUcastPkts' => $model->ifOutUcastPkts,
            'ifOutUcastPkts_prev' => $model->ifOutUcastPkts_prev,
            'ifOutUcastPkts_delta' => $model->ifOutUcastPkts_delta,
        ]);
    }

    protected function getExportHeaders(): array
    {
        return $this->insertAfter(parent::getExportHeaders(), 'Out Rate (bps)', [
            'Unicast In Total',
            'Unicast In Previous',
            'Unicast In Change',
            'Unicast In Rate (pps)',
            'Unicast Out Total',
            'Unicast Out Previous',
            'Unicast Out Change',
            'Unicast Out Rate (pps)',
        ]);
    }

    protected function formatExportRow(Model $port): array
    {
        return $this->insertAfter(parent::formatExportRow($port), 'out_rate', [
            'unicast_in_total' => $port->ifInUcastPkts,
            'unicast_in_prev' => $port->ifInUcastPkts_prev,
            'unicast_in_delta' => $port->ifInUcastPkts_delta,
            'unicast_in_rate' => $port->ifInUcastPkts_rate,
            'unicast_out_total' => $port->ifOutUcastPkts,
            'unicast_out_prev' => $port->ifOutUcastPkts_prev,
            'unicast_out_delta' => $port->ifOutUcastPkts_delta,
            'unicast_out_rate' => $port->ifOutUcastPkts_rate,
        ]);
    }
}
