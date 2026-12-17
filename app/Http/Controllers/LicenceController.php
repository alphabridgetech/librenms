<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class LicenceController extends Controller
{
    
    public function licenceUpload(Request $request)
    {
        $request->validate([
            'license_file' => 'required|file',
        ]);

        $file = $request->file('license_file');
        $destinationPath = base_path();

        $file->move($destinationPath, 'license.key');

        // apply the new licence's user / switch limits now, not in 5 minutes
        \App\Services\LicenceLimits::use(null);
        $result = \App\Services\LicenceLimits::enforce();
        $changes = [];
        if ($result['blocked']) {
            $changes[] = count($result['blocked']) . ' switch(es) disabled by the licence limits';
        }
        if ($result['released']) {
            $changes[] = count($result['released']) . ' switch(es) allowed again';
        }

        return redirect()->back()->with('success', 'License file uploaded successfully.' . ($changes ? ' ' . implode(', ', $changes) . '.' : ''));
    }

    public function uploadPublicKey(Request $request)
    {
        $request->validate([
            'public_key' => 'required|file',
        ]);

        $file = $request->file('public_key');
        $destinationPath = base_path();

        $file->move($destinationPath, 'public.key');

        return redirect()->back()->with('success', 'Public key uploaded successfully.');
    }

}
