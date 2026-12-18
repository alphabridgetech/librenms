<?php

/*
|--------------------------------------------------------------------------
| Telequill API routes (/api/v0/...)
|--------------------------------------------------------------------------
|
| Loaded by App\Providers\TelequillServiceProvider with the 'api' middleware and
| the /api prefix, before LibreNMS' routes/api.php, so these are matched before
| LibreNMS' "api_not_found" catch-all.
|
| This file is Telequill's own: pulling LibreNMS never touches it.
|
*/

use Illuminate\Support\Facades\Route;

Route::prefix('v0')->group(function (): void {
    // Telequill: licence usage, Template Push and the chatbot (admin only)
    Route::middleware(['can:admin'])->group(function (): void {
        // licence user / switch usage and limits (App\Services\LicenceLimits)
        Route::get('licence', fn () => response()->json(['status' => 'ok'] + \App\Services\LicenceLimits::usage()))->name('licence.usage');
        Route::get('templates', [App\Api\Controllers\TemplatePushApiController::class, 'index'])->name('templates.list');
        Route::post('templates/push', [App\Api\Controllers\TemplatePushApiController::class, 'push'])->name('templates.push');
        Route::get('templates/{name}', [App\Api\Controllers\TemplatePushApiController::class, 'show'])->name('templates.show');
        Route::post('chatbot/message', [App\Http\Controllers\ChatBotController::class, 'message']);
    });

    // Telequill device configuration (KunalApiController).
    // Admins: every device. Other users: only devices granted to them.
    // Routes without a {hostname} stay admin-only. See TelequillDeviceAccess.
    Route::middleware([\App\Http\Middleware\TelequillDeviceAccess::class, \App\Http\Middleware\TelequillSshCheck::class])->group(function () {
        //kunal api add for configuration changes
        Route::post('testapi', [App\Api\Controllers\KunalApiController::class, 'testFunction'])->name('testFunction');
        Route::get('systeminfo/{hostname}', [App\Api\Controllers\KunalApiController::class, 'systeminfo'])->name('systeminfo');
        Route::get('gethostname/{hostname}', [App\Api\Controllers\KunalApiController::class, 'gethostname'])->name('gethostname');
        Route::post('changehostname/{hostname}', [App\Api\Controllers\KunalApiController::class, 'changehostname']);
        Route::get('getvlan/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getvlan'])->name('getvlan');
        Route::post('addvlan/{hostname}', [App\Api\Controllers\KunalApiController::class, 'addvlan']);
        Route::get('job-status/{jobId}', [App\Api\Controllers\KunalApiController::class, 'jobStatus']);
        Route::post('devicereboot/{hostname}', [App\Api\Controllers\KunalApiController::class, 'devicereboot']);
        Route::post('vlan/batch/{hostname}', [App\Api\Controllers\KunalApiController::class, 'addvlanbatch']);
        Route::get('vlan/interface/{hostname}', [App\Api\Controllers\KunalApiController::class, 'showvlaninterface']);
        Route::post('changemtu/{hostname}', [App\Api\Controllers\KunalApiController::class, 'changemtu']);
        Route::get('getmtu/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getmtu'])->name('getmtu');
        Route::get('getlldp/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getlldp'])->name('getlldp');
        Route::post('changelldp/{hostname}', [App\Api\Controllers\KunalApiController::class, 'changelldp']);
        Route::get('getlldpinterface/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getlldpinterface'])->name('getlldpinterface');
        Route::post('lldp/interface/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setlldpinterface'])->name('lldp.interface.set');
        Route::get('lldp/100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getlldp100g'])->name('lldp.100g.show');
        Route::post('lldp/100g/base/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setlldp100gbase'])->name('lldp.100g.base.set');
        Route::post('lldp/100g/ports/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setlldp100gport'])->name('lldp.100g.ports.set');
        Route::get('l2/stp100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstp100g'])->name('l2.stp100g.show');
        Route::post('l2/stp100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstp100g'])->name('l2.stp100g.set');
        Route::get('dhcpsnooping/100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpsnoop100g'])->name('dhcpsnooping.100g.show');
        Route::post('dhcpsnooping/100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpsnoop100g'])->name('dhcpsnooping.100g.set');
        Route::get('vlan/100g/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getvlan100g'])->name('vlan.100g.show');
        Route::post('vlan/100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setvlan100g'])->name('vlan.100g.set');
        Route::get('vlan/100g/ports/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportvlan100g'])->name('vlan.100g.ports.show');
        Route::post('vlan/100g/ports/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportvlan100g'])->name('vlan.100g.ports.set');
        Route::get('igmp/100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmp100g'])->name('igmp.100g.show');
        Route::post('igmp/100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmp100g'])->name('igmp.100g.set');
        Route::get('portconfig/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportconfiguration'])->name('portconfig.show');
        Route::post('portconfig/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportconfiguration'])->name('portconfig.set');
        Route::get('ratelimit/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getratelimit'])->name('ratelimit.show');
        Route::post('ratelimit/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setratelimit'])->name('ratelimit.set');
        Route::get('portmirror/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportmirror'])->name('portmirror.show');
        Route::post('portmirror/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportmirror'])->name('portmirror.set');
        Route::get('keepalive/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getkeepalive'])->name('keepalive.show');
        Route::post('keepalive/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setkeepalive'])->name('keepalive.set');
        Route::get('dhcp/client/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpclient'])->name('dhcp.client.show');
        Route::post('dhcp/client/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpclient'])->name('dhcp.client.set');
        Route::get('dhcp/server/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpserver'])->name('dhcp.server.show');
        Route::post('dhcp/server/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpserver'])->name('dhcp.server.set');
        Route::post('dhcp/server/pool/{hostname}', [App\Api\Controllers\KunalApiController::class, 'savedhcppool'])->name('dhcp.server.pool');
        Route::post('dhcp/server/pool/delete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'deletedhcppool'])->name('dhcp.server.pool.delete');
        Route::get('ipv6dhcp/client/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getipv6dhcpclient'])->name('ipv6dhcp.client.show');
        Route::post('ipv6dhcp/client/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setipv6dhcpclient'])->name('ipv6dhcp.client.set');
        Route::get('ipv6dhcp/server/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getipv6dhcpserver'])->name('ipv6dhcp.server.show');
        Route::post('ipv6dhcp/server/pool/{hostname}', [App\Api\Controllers\KunalApiController::class, 'saveipv6dhcppool'])->name('ipv6dhcp.server.pool');
        Route::post('ipv6dhcp/server/pool/delete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'deleteipv6dhcppool'])->name('ipv6dhcp.server.pool.delete');
        Route::get('stormcontrol/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstormcontrol'])->name('stormcontrol.show');
        Route::post('stormcontrol/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstormcontrol'])->name('stormcontrol.set');
        Route::get('portfilter/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportfilter'])->name('portfilter.show');
        Route::post('portfilter/global/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportfilterglobal'])->name('portfilter.global');
        Route::post('portfilter/interface/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportfilterinterface'])->name('portfilter.interface');
        Route::post('cableinfo/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getcableinfo'])->name('cableinfo.show');
        Route::get('loopbackdetection/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getloopbackdetection'])->name('loopbackdetection.show');
        Route::post('loopbackdetection/global/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setloopbackdetectionglobal'])->name('loopbackdetection.global');
        Route::post('loopbackdetection/interface/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setloopbackdetectioninterface'])->name('loopbackdetection.interface');
        Route::get('portprotect/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportprotect'])->name('portprotect.show');
        Route::post('portprotect/group/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportprotectgroup'])->name('portprotect.group.set');
        Route::post('portprotect/interface/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportprotectinterface'])->name('portprotect.interface.set');
        Route::get('portsecurity/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportsecurity'])->name('portsecurity.show');
        Route::post('portsecurity/mode/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportsecuritymode'])->name('portsecurity.mode.set');
        Route::post('portsecurity/staticmac/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportsecuritystaticmac'])->name('portsecurity.staticmac.set');
        Route::post('portsecurity/ipmac/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportsecurityipmac'])->name('portsecurity.ipmac.set');
        Route::get('gvrp/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getgvrp'])->name('gvrp.show');
        Route::post('gvrp/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setgvrp'])->name('gvrp.set');
        Route::get('gvrp/global/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getgvrpglobal'])->name('gvrp.global.show');
        Route::post('gvrp/global/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setgvrpglobal'])->name('gvrp.global.set');
        Route::get('pdp/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getpdp'])->name('pdp.show');
        Route::post('pdp/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setpdp'])->name('pdp.set');
        Route::get('pdp/interface/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getpdpinterface'])->name('pdp.interface.show');
        Route::post('pdp/interface/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setpdpinterface'])->name('pdp.interface.set');
        Route::get('mqtt/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getmqtt'])->name('mqtt.show');
        Route::post('mqtt/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setmqtt'])->name('mqtt.set');
        Route::get('ddm/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getddm'])->name('ddm.show');
        Route::post('ddm/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setddm'])->name('ddm.set');
        Route::get('igmp/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmpsnooping'])->name('igmp.show');
        Route::post('igmp/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmpsnooping'])->name('igmp.set');
        Route::get('igmp/vlan/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmpsnoopingvlan'])->name('igmp.vlan.show');
        Route::post('igmp/vlan/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmpsnoopingvlan'])->name('igmp.vlan.set');
        Route::get('igmp/multicast/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmpmulticastgroups'])->name('igmp.multicast.show');
        Route::post('igmp/multicast/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmpmulticastaddress'])->name('igmp.multicast.set');
        Route::get('igmp/filter/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmpvlanfilters'])->name('igmp.filter.show');
        Route::post('igmp/filter/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmpvlanfilter'])->name('igmp.filter.set');
        Route::post('igmp/filter/delete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'deleteigmpvlanfilter'])->name('igmp.filter.delete');
        Route::get('privatevlan/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getprivatevlan'])->name('privatevlan.show');
        Route::post('privatevlan/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setprivatevlan'])->name('privatevlan.set');
        Route::get('privatevlan/port/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getprivatevlanport'])->name('privatevlan.port.show');
        Route::post('privatevlan/port/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setprivatevlanport'])->name('privatevlan.port.set');
        Route::get('dhcpsnooping/global/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpglobal'])->name('dhcpsnooping.global.show');
        Route::post('dhcpsnooping/global/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpglobal'])->name('dhcpsnooping.global.set');
        Route::get('dhcpsnooping/vlan/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpvlan'])->name('dhcpsnooping.vlan.show');
        Route::post('dhcpsnooping/vlan/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpvlan'])->name('dhcpsnooping.vlan.set');
        Route::get('dhcpsnooping/interface/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpinterface'])->name('dhcpsnooping.interface.show');
        Route::post('dhcpsnooping/interface/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpinterface'])->name('dhcpsnooping.interface.set');
        Route::get('dhcpsnooping/option82/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpoption82'])->name('dhcpsnooping.option82.show');
        Route::post('dhcpsnooping/option82/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpoption82'])->name('dhcpsnooping.option82.set');
        Route::get('dhcpsnooping/binding/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpbinding'])->name('dhcpsnooping.binding.show');
        Route::get('dhcpsnooping/binding/applied/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcpbindingapplied'])->name('dhcpsnooping.binding.applied.show');
        Route::post('dhcpsnooping/binding/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcpbinding'])->name('dhcpsnooping.binding.set');
        Route::get('stp/global/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstpglobal'])->name('stp.global.show');
        Route::post('stp/global/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstpglobal'])->name('stp.global.set');
        Route::get('stp/mst/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstpmst'])->name('stp.mst.show');
        Route::post('stp/mst/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstpmst'])->name('stp.mst.set');
        Route::get('stp/port/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstpport'])->name('stp.port.show');
        Route::post('stp/port/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstpport'])->name('stp.port.set');
        Route::get('stp/portguard/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstpportguard'])->name('stp.portguard.show');
        Route::post('stp/portguard/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstpportguard'])->name('stp.portguard.set');
        Route::get('devicecapabilities/{hostname}', [App\Api\Controllers\KunalApiController::class, 'devicecapabilities'])->name('devicecapabilities');
        Route::get('l3/ipv6route/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getipv6route'])->name('l3.ipv6route.show');
        Route::post('l3/ipv6route/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setipv6route'])->name('l3.ipv6route.set');
        Route::get('l3/staticroute/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getstaticroute'])->name('l3.staticroute.show');
        Route::post('l3/staticroute/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setstaticroute'])->name('l3.staticroute.set');
        Route::post('l3/staticroute/edit/{hostname}', [App\Api\Controllers\KunalApiController::class, 'editstaticroute'])->name('l3.staticroute.edit');
        Route::get('l3/vlanip/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getvlaninterfaceip'])->name('l3.vlanip.show');
        Route::post('l3/vlanip/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setvlaninterfaceip'])->name('l3.vlanip.set');
        Route::get('l3/vlanipv6/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getvlaninterfaceipv6'])->name('l3.vlanipv6.show');
        Route::post('l3/vlanipv6/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setvlaninterfaceipv6'])->name('l3.vlanipv6.set');
        Route::get('l3/igmpproxy/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getigmpproxy'])->name('l3.igmpproxy.show');
        Route::post('l3/igmpproxy/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setigmpproxy'])->name('l3.igmpproxy.set');
        Route::get('l3/dhcp100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getdhcp100g'])->name('l3.dhcp100g.show');
        Route::post('l3/dhcp100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setdhcp100g'])->name('l3.dhcp100g.set');
        Route::get('l3/ospf100g/show/{section}/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getospf100g'])->name('l3.ospf100g.show');
        Route::post('l3/ospf100g/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setospf100g'])->name('l3.ospf100g.set');
        Route::post('l3/ipv6route/batchdelete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'batchdeleteipv6route'])->name('l3.ipv6route.batchdelete');
        Route::post('l3/staticroute/batchdelete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'batchdeletestaticroute'])->name('l3.staticroute.batchdelete');
        Route::post('l3/vlanip/batchdelete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'batchdeletevlaninterfaceip'])->name('l3.vlanip.batchdelete');
        Route::post('l3/vlanipv6/batchdelete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'batchdeletevlaninterfaceipv6'])->name('l3.vlanipv6.batchdelete');
        Route::get('mld/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getmldsnooping'])->name('mld.show');
        Route::post('mld/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setmldsnooping'])->name('mld.set');
        Route::get('erps/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'geterps'])->name('erps.show');
        Route::post('erps/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'seterps'])->name('erps.set');
        Route::get('etherring/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getethernetring'])->name('etherring.show');
        Route::post('etherring/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setethernetring'])->name('etherring.set');
        Route::get('multiplering/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getmultiplering'])->name('multiplering.show');
        Route::post('multiplering/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setmultiplering'])->name('multiplering.set');
        Route::get('vlan/interface/attribute/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getinterfacevlanattribute'])->name('vlan.interface.attribute.show');
        Route::post('vlan/interface/attribute/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setinterfacevlanattribute'])->name('vlan.interface.attribute.set');
        Route::post('vlan/edit/{hostname}', [App\Api\Controllers\KunalApiController::class, 'editvlanconfiguration'])->name('vlan.edit');
        Route::get('vlan/voice/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getvoicevlan'])->name('vlan.voice.show');
        Route::post('vlan/voice/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setvoicevlan'])->name('vlan.voice.set');
        Route::get('vlan/interface/voice/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getinterfacevoicevlan'])->name('vlan.interface.voice.show');
        Route::post('vlan/interface/voice/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setinterfacevoicevlan'])->name('vlan.interface.voice.set');
        Route::post('vlandelete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'vlandelete'])->name('vlandelete');
        Route::get('voicevlanshow/{hostname}', [App\Api\Controllers\KunalApiController::class, 'voicevlanshow'])->name('voicevlanshow');
        Route::post('voicevlan/batch/{hostname}', [App\Api\Controllers\KunalApiController::class, 'voicevlandelete'])->name('voicevlandelete');
        Route::get('arp/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'showbasicarp'])->name('arp.show');
        Route::post('arp/add/{hostname}', [App\Api\Controllers\KunalApiController::class, 'addbasicarp'])->name('arp.add');
        Route::post('arp/edit/{hostname}', [App\Api\Controllers\KunalApiController::class, 'editbasicarp'])->name('arp.edit');
        Route::post('arp/delete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'deletebasicarp'])->name('arp.delete');
        Route::get('backuplink/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getbackuplink'])->name('backuplink.show');
        Route::post('backuplink/set/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setbackuplink'])->name('backuplink.set');
        Route::get('portchannel/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportaggregate'])->name('portchannel.show');
        Route::post('portchannel/add/{hostname}', [App\Api\Controllers\KunalApiController::class, 'addportaggregate'])->name('portchannel.add');
        Route::post('portchannel/edit/{hostname}', [App\Api\Controllers\KunalApiController::class, 'editportaggregate'])->name('portchannel.edit');
        Route::post('portchannel/delete/{hostname}', [App\Api\Controllers\KunalApiController::class, 'deleteportaggregate'])->name('portchannel.delete');
        Route::get('portchannel/loadbalance/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'getportchannelloadbalance'])->name('portchannel.loadbalance.show');
        Route::post('portchannel/loadbalance/{hostname}', [App\Api\Controllers\KunalApiController::class, 'setportchannelloadbalance'])->name('portchannel.loadbalance');
        Route::post('tftpupload/{hostname}', [App\Api\Controllers\KunalApiController::class, 'tftpupload'])->name('tftpupload');
        Route::post('tftpexport/{hostname}', [App\Api\Controllers\KunalApiController::class, 'tftpexport'])->name('tftpexport'); 
        Route::post('tftp/schedule', [App\Api\Controllers\KunalApiController::class, 'saveTftpSchedule'])->name('tftp.schedule');
        //for vlan configure
        Route::post('vlan/configure/{hostname}', [App\Api\Controllers\KunalApiController::class, 'vlanconfigure'])->name('configure.vlan');       
        Route::post('vlan/configure-trunk/{hostname}', [App\Api\Controllers\KunalApiController::class, 'vlanconfiguretrunk'])->name('vlan.configure.trunk');       
        Route::post('network/interface/config/{hostname}', [App\Api\Controllers\KunalApiController::class, 'network_interface_config'])->name('network.interface.config');  
        Route::get('ntp/{hostname}', [App\Api\Controllers\KunalApiController::class, 'ntp'])->name('ntp');
        Route::post('interface/reset/{hostname}', [App\Api\Controllers\KunalApiController::class, 'interfacereset'])->name('interfacereset');
        Route::post('cngportstatus/{hostname}', [App\Api\Controllers\KunalApiController::class, 'cngportstatus'])->name('cngportstatus');

        //config save
        Route::post('network/cmd/config/{hostname}', [App\Api\Controllers\KunalApiController::class, 'network_cmd_config'])->name('network.cmd.config'); 

        //particular interface show cmd
        Route::post('network/interface/show/{hostname}', [App\Api\Controllers\KunalApiController::class, 'network_interface_show'])->name('network.interface.show');
    });
});
