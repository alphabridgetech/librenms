<?php

/*
|--------------------------------------------------------------------------
| Telequill web routes
|--------------------------------------------------------------------------
|
| Loaded by App\Providers\TelequillServiceProvider with the 'web' middleware,
| before LibreNMS' routes/web.php, so a Telequill URL wins where the two overlap
| (for example /device/{id}/configuration over LibreNMS' legacy device URLs).
| The licence check for logged-in pages is App\Http\Middleware\TelequillLicenseGate.
|
| This file is Telequill's own: pulling LibreNMS never touches it.
|
*/

use App\Http\Controllers\AlarmArchiveController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ChatBotController;
use App\Http\Controllers\Device\Tabs\alphabridgeController;
use App\Http\Controllers\DeviceBulkDeleteController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\JenkinsTestController;
use App\Http\Controllers\LicenceController;
use App\Http\Controllers\MibsUploadController;
use App\Http\Controllers\PortStatusAlertController;
use App\Http\Controllers\SfpInventoryController;
use App\Http\Controllers\SystemBulkUploadController;
use App\Http\Controllers\Table;
use App\Http\Controllers\Telequill\DeviceAutoDiscoveryController as TelequillDeviceAutoDiscoveryController;
use App\Http\Controllers\Telequill\Table\EventlogController as TelequillEventlogController;
use App\Http\Controllers\Telequill\AlertRuleController;
use App\Http\Controllers\Telequill\AlertsApiController;
use App\Http\Controllers\Telequill\LegacyPageController;
use App\Http\Controllers\Telequill\NetMap3dController;
use App\Http\Controllers\TemplatePushController;
use App\Http\Controllers\TftpDownloadController;
use App\Http\Controllers\VLANController;
use App\Http\Controllers\ZtpController;
use App\Services\LicenceLimits;
use App\Services\LicenseVerifier;
use App\Services\TelequillDefaults;
use Illuminate\Support\Facades\Route;

// TFTP download
Route::get('/tftp/download/{file}', [TftpDownloadController::class, 'download'])->name('tftp.download');

// Licence uploads: logged-in admins only, and not licence-checked, so an
// expired/invalid licence can still be replaced from the licence error page.
// Gluster Dashboard (Settings menu), when Settings > Gluster > Enable is on
Route::middleware(['auth', 'can:admin'])->get('/gluster', [\App\Http\Controllers\Telequill\GlusterController::class, 'index'])->name('telequill.gluster');

Route::middleware(['auth', 'can:admin'])->group(function (): void {
    Route::post('/license/upload', [LicenceController::class, 'licenceUpload'])->name('license.upload');
    Route::post('/license/upload-key', [LicenceController::class, 'uploadPublicKey'])->name('license.upload-key');
});

// ZTP: public endpoint, called by the switch during boot (no auth required)
Route::get('/ztp/config/{mac}', [ZtpController::class, 'serveConfig'])->name('ztp.config');

Route::middleware(['auth'])->group(function (): void {
    Route::get('/license', function () {
        $verifier = new LicenseVerifier();
        $result = $verifier->verify();
        $license = $result['license'];

        $licenseFilePath = base_path('license.key');
        $licenseFileInfo = null;
        $licenseFileContent = null;
        if (file_exists($licenseFilePath)) {
            $licenseFileInfo = [
                'filename' => 'license.key',
                'path' => $licenseFilePath,
                'size' => filesize($licenseFilePath),
                'last_modified' => date('Y-m-d H:i:s', filemtime($licenseFilePath)),
            ];
            $licenseFileContent = json_decode(file_get_contents($licenseFilePath), true);
        }

        return view('licence.licence', [
            'product' => $license['product'] ?? 'Unknown',
            'expiry' => $license['expiry'] ?? 'N/A',
            'maxUsers' => $license['max_users'] ?? 'Unlimited',
            'domain' => $license['domain'] ?? 'N/A',
            'licenseKey' => $license['license_key'] ?? 'N/A',
            'licenseFileInfo' => $licenseFileInfo,
            'licenseFileContent' => $licenseFileContent,
            'usage' => LicenceLimits::usage(),
        ]);
    })->name('license.smenu');

    // VLAN pages
    Route::get('/submenu1-1', [VLANController::class, 'showSubmenu']);
    Route::get('/tabs/vlan-config', [VLANController::class, 'vlanConfigTab'])->name('vlan-config-page');
    Route::get('/vlan/edit/{id}', [VLANController::class, 'editVlan']);
    Route::post('/vlan/update', [VLANController::class, 'updateVlan']);
    Route::get('/vlan/add', [VLANController::class, 'addVlan']);
    Route::post('/vlan/store', [VLANController::class, 'storeVlan'])->name('vlan.store');
    Route::post('/vlan/delete-batch', [VLANController::class, 'deleteBatch'])->name('vlan.deleteBatch');
    Route::get('tabs/vlan-batch', [VLANController::class, 'vlanBatchTab'])->name('vlan-batch-page');
    Route::post('/vlan/batch/store', [VLANController::class, 'storeBatchVlan'])->name('vlan.batch.store');
    Route::get('tabs/interface-vlan-attr', [VLANController::class, 'interfaceVlanAttrTab']);

    // voice VLAN
    Route::get('tabs/voice-vlan', [VLANController::class, 'voiceVlanTab']);
    Route::get('/voice/vlan/add', [VLANController::class, 'addVoiceVlan']);
    Route::post('/voice/vlan/store', [VLANController::class, 'storeVoiceVlan'])->name('voice.vlan.store');
    Route::post('/voice/vlan/delete', [VLANController::class, 'deleteVoiceVlan'])->name('voice.vlan.delete');

    // VLAN interfaces
    Route::get('tabs/interface-voice-vlan', [VLANController::class, 'interfaceVoiceVlanTab']);
    Route::get('/vlan/interface/edit', [VLANController::class, 'editVlanInterface']);
    Route::post('/vlan-interface/save', [VLANController::class, 'runVlanAttributeinterface'])->name('vlan.interface.save');

    Route::post('/run-ansible', [alphabridgeController::class, 'runPlaybook'])->name('run.ansible');
    Route::post('/vlan-config', [alphabridgeController::class, 'configureVlan'])->name('vlan.configure');
    Route::get('/ansible-log', function () {
        $logFile = TelequillDefaults::ansiblePath('ansible_log.txt');

        if (! file_exists($logFile)) {
            return response()->json(['message' => 'No logs available yet.'], 404);
        }

        return response()->json(['log' => file_get_contents($logFile)]);
    });

    Route::any('sfp-inventory', SfpInventoryController::class)->name('sfp-inventory');

    // MIB upload
    Route::resource('mibs', MibsUploadController::class);
    Route::get('mibs/download/{id}', [MibsUploadController::class, 'download'])->name('mibs.download');

    // system software bulk upload, add host by IP, template push
    Route::resource('syssoftbulk', SystemBulkUploadController::class);
    Route::get('addhost/ip', [SystemBulkUploadController::class, 'addHostIp'])->name('addhost.ip');
    Route::post('addhost/ip/save', [SystemBulkUploadController::class, 'addHostIpsave'])->name('addhost.ip.save');
    Route::post('addhost/ip/template/save', [SystemBulkUploadController::class, 'saveIpTemplate'])->name('addhost.ip.template.save');
    Route::get('addhost/template', [TemplatePushController::class, 'addHostTemplate'])->name('addhost.template');
    Route::post('addhost/template/save', [TemplatePushController::class, 'addHostTemplateSave'])->name('addhost.template.save');
    Route::post('addhost/template/store', [TemplatePushController::class, 'storeTemplate'])->name('addhost.template.store');
    Route::post('addhost/template/delete', [TemplatePushController::class, 'destroyTemplate'])->name('addhost.template.delete');
    Route::get('addhost/template/last-values', [TemplatePushController::class, 'getLastTemplateValues'])->name('addhost.template.last-values');
    Route::get('addhost/ip/file-content', [SystemBulkUploadController::class, 'getUploadedFileContent'])->name('addhost.ip.file-content');
    Route::post('addhost/ports/fetch', [TemplatePushController::class, 'getDevicePorts'])->name('addhost.ports.fetch');
    Route::get('/system/bulk-upload', [SystemBulkUploadController::class, 'index'])->name('system.bulk.upload');
    Route::post('/system/bulk-upload/process', [SystemBulkUploadController::class, 'process'])->name('system.bulk.upload.process');

    // ZTP (Zero Touch Provisioning) management
    Route::resource('ztp', ZtpController::class)->except(['show']);
    Route::post('ztp/{ztp}/reset', [ZtpController::class, 'resetStatus'])->name('ztp.reset');

    // Chatbot. Saved chats are registered before the resource so "conversations" is not taken as {chatbot}.
    Route::prefix('chatbot/conversations')->name('chatbot.conversations.')->group(function (): void {
        Route::get('/', [ChatBotController::class, 'conversations'])->name('index');
        Route::get('{id}', [ChatBotController::class, 'showConversation'])->whereNumber('id')->name('show');
        Route::patch('{id}', [ChatBotController::class, 'renameConversation'])->whereNumber('id')->name('rename');
        Route::delete('{id}/messages', [ChatBotController::class, 'clearConversation'])->whereNumber('id')->name('clear');
        Route::delete('{id}', [ChatBotController::class, 'deleteConversation'])->whereNumber('id')->name('delete');
        Route::post('{id}/confirm', [ChatBotController::class, 'confirmAction'])->whereNumber('id')->name('confirm');
        Route::post('{id}/cancel', [ChatBotController::class, 'cancelAction'])->whereNumber('id')->name('cancel');
        Route::post('{id}/resend', [ChatBotController::class, 'resend'])->whereNumber('id')->name('resend');
    });
    Route::resource('chatbot', ChatBotController::class);
    Route::post('chatbot/messages', [ChatBotController::class, 'message'])->name('chatbot.message');

    // Jenkins test runner
    Route::middleware('can:admin')->prefix('jenkins')->name('jenkins.')->group(function (): void {
        Route::get('/', [JenkinsTestController::class, 'index'])->name('index');
        Route::get('api/jobs', [JenkinsTestController::class, 'jobs'])->name('jobs');
        Route::get('api/job/{job}', [JenkinsTestController::class, 'job'])->name('job');
        Route::post('api/job/{job}/run', [JenkinsTestController::class, 'run'])->name('run');
        Route::post('api/job/{job}/{build}/stop', [JenkinsTestController::class, 'stop'])->whereNumber('build')->name('stop');
        Route::get('api/job/{job}/{build}/tests', [JenkinsTestController::class, 'tests'])->whereNumber('build')->name('tests');
        Route::get('api/job/{job}/{build}/console', [JenkinsTestController::class, 'console'])->whereNumber('build')->name('console');
    });

    // Backups. ajax.redirect lets every action here answer an AJAX call with JSON instead of a
    // full-page redirect, so the Backup Management page never reloads or loses its active tab.
    Route::middleware('ajax.redirect')->group(function (): void {
        Route::get('/backup', [BackupController::class, 'index'])->name('backup.index')->middleware('can:admin');
        Route::post('/backup/run', [BackupController::class, 'store'])->name('backup.run')->middleware('can:admin');
        Route::post('/backup/upload', [BackupController::class, 'upload'])->name('backup.upload')->middleware('can:admin');
        Route::get('/backup/download/{filename}', [BackupController::class, 'download'])->name('backup.download')->middleware('can:admin');
        Route::delete('/backup/delete/{filename}', [BackupController::class, 'destroy'])->name('backup.delete')->middleware('can:admin');
        Route::post('/backup/restore/{filename}', [BackupController::class, 'restore'])->name('backup.restore')->middleware('can:admin');
        Route::post('/backup/schedule', [BackupController::class, 'saveSchedule'])->name('backup.save-schedule')->middleware('can:admin');

        // RRD backups
        Route::post('/backup/rrd/run', [BackupController::class, 'storeRrd'])->name('backup.rrd.run')->middleware('can:admin');
        Route::post('/backup/rrd/upload', [BackupController::class, 'uploadRrd'])->name('backup.rrd.upload')->middleware('can:admin');
        Route::get('/backup/rrd/download/{filename}', [BackupController::class, 'downloadRrd'])->name('backup.rrd.download')->middleware('can:admin');
        Route::delete('/backup/rrd/delete/{filename}', [BackupController::class, 'destroyRrd'])->name('backup.rrd.delete')->middleware('can:admin');
        Route::post('/backup/rrd/restore/{filename}', [BackupController::class, 'restoreRrd'])->name('backup.rrd.restore')->middleware('can:admin');
        Route::post('/backup/rrd/schedule', [BackupController::class, 'saveRrdSchedule'])->name('backup.rrd.save-schedule')->middleware('can:admin');

        // node / device startup-config backups
        Route::post('/backup/node/run', [BackupController::class, 'storeNode'])->name('backup.node.run')->middleware('can:admin');
        Route::post('/backup/node/upload', [BackupController::class, 'uploadNode'])->name('backup.node.upload')->middleware('can:admin');
        Route::post('/backup/node/schedule', [BackupController::class, 'saveNodeSchedule'])->name('backup.node.save-schedule')->middleware('can:admin');
        Route::get('/backup/node/download/{filename}', [BackupController::class, 'downloadNode'])->name('backup.node.download')->middleware('can:admin');
        Route::delete('/backup/node/delete/{filename}', [BackupController::class, 'destroyNode'])->name('backup.node.delete')->middleware('can:admin');
        Route::post('/backup/node/restore/{filename}', [BackupController::class, 'restoreNode'])->name('backup.node.restore')->middleware('can:admin');

        // alarm history archive
        Route::get('/alerts/archive', [AlarmArchiveController::class, 'index'])->name('alerts.archive.index');
        Route::post('/alerts/archive/run', [AlarmArchiveController::class, 'store'])->name('alerts.archive.store')->middleware('can:admin');
        Route::post('/alerts/archive/upload', [AlarmArchiveController::class, 'upload'])->name('alerts.archive.upload')->middleware('can:admin');
        Route::get('/alerts/archive/download/{id}', [AlarmArchiveController::class, 'download'])->name('alerts.archive.download')->middleware('can:admin');
        Route::get('/alerts/archive/view/{id}', [AlarmArchiveController::class, 'view'])->name('alerts.archive.view');
        Route::delete('/alerts/archive/delete/{id}', [AlarmArchiveController::class, 'destroy'])->name('alerts.archive.destroy')->middleware('can:admin');
        Route::post('/alerts/archive/settings', [AlarmArchiveController::class, 'saveSettings'])->name('alerts.archive.settings')->middleware('can:admin');
    });

    // Telequill's own legacy pages (LibreNMS removed its catch-all LegacyController)
    Route::any('{page}/{vars?}', LegacyPageController::class)
        ->whereIn('page', ['addbulkhost', 'ajax_csv_template', 'telequill_chatbot'])->where('vars', '.*')->name('telequill.legacy');
    // Devices > Auto Discovery: scan a subnet and add the devices found, like the first run page
    Route::get('/auto-discovery', [TelequillDeviceAutoDiscoveryController::class, 'index'])->name('telequill.auto-discovery');
    Route::post('/auto-discovery/scan', [TelequillDeviceAutoDiscoveryController::class, 'scan'])->name('telequill.auto-discovery.scan');
    Route::post('/auto-discovery/add', [TelequillDeviceAutoDiscoveryController::class, 'add'])->name('telequill.auto-discovery.add');

    // before delhost/{vars?}, which would otherwise catch delhost/bulk
    Route::post('/delhost/bulk', DeviceBulkDeleteController::class)->middleware('can:admin')->name('delhost.bulk');
    Route::any('delhost/{vars?}', LegacyPageController::class)
        ->defaults('page', 'delhost')->where('vars', '.*')->middleware('can:admin')->name('telequill.delhost');

    // device Configuration tab; sub pages arrive as {vars} (ConfigurationController reads route('vars'))
    Route::match(['get', 'post'], 'device/{device}/configuration/{vars?}', [DeviceController::class, 'index'])
        ->whereNumber('device')->defaults('tab', 'configuration')->where('vars', '.*')->name('device.configuration');

    Route::get('map3d/{vars?}', [NetMap3dController::class, 'show'])->name('map3d')->where('vars', '.*');

    // alert rules: export and the SNMP forward switch
    Route::get('alert-rules/bulk-export', [AlertRuleController::class, 'bulkExport'])->name('alert-rules.bulk-export');
    Route::put('alert-rule/{alert_rule}/toggle-snmp', [AlertRuleController::class, 'toggleSnmp'])->name('alert-rule.toggle-snmp');

    Route::prefix('ajax')->group(function (): void {
        Route::get('/alerts-api', [AlertsApiController::class, 'getAlerts']);
        Route::get('/port-status-alerts-api', [PortStatusAlertController::class, 'apiOpen']);

        Route::prefix('table')->group(function (): void {
            Route::post('devices/poll-all', \App\Http\Controllers\Telequill\PollAllDevicesController::class)->middleware('can:admin')->name('ajax.devices.poll-all');
            Route::post('eventlog/forward', [TelequillEventlogController::class, 'forward'])->middleware('can:admin')->name('ajax.eventlog.forward');
            Route::post('eventlog/forward/test', [TelequillEventlogController::class, 'testForward'])->middleware('can:admin')->name('ajax.eventlog.forward.test');
            Route::post('eventlog/forward-snmptrap', [TelequillEventlogController::class, 'forwardSnmpTrap'])->middleware('can:admin')->name('ajax.eventlog.forward-snmptrap');
            Route::post('eventlog/forward-snmptrap/test', [TelequillEventlogController::class, 'testForwardSnmpTrap'])->middleware('can:admin')->name('ajax.eventlog.forward-snmptrap.test');
            Route::get('eventlog/export', [TelequillEventlogController::class, 'export']);
            Route::post('sfp-inventory', Table\SfpInventoryController::class)->name('table.sfp-inventory');
            Route::get('sfp-inventory/export', [Table\SfpInventoryController::class, 'export'])->name('table.sfp-inventory.export');
            Route::post('port-statistics', Table\PortStatisticsController::class);
            Route::get('port-statistics/export', [Table\PortStatisticsController::class, 'export'])->name('table.port-statistics.export');
        });
    });
});
