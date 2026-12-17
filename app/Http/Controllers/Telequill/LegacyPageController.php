<?php

namespace App\Http\Controllers\Telequill;

use App\Facades\LibrenmsConfig;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Serves Telequill's own legacy pages (includes/html/pages/*.inc.php).
 *
 * Upstream LibreNMS removed its catch-all LegacyController (#21375). Only the
 * Telequill pages listed in routes/web.php are served here, the old LibreNMS
 * pages have Laravel replacements upstream.
 */
class LegacyPageController extends Controller
{
    public function __invoke(Request $request, string $page)
    {
        $file = base_path('includes/html/pages/' . basename($page) . '.inc.php');
        abort_unless(is_file($file), 404);

        // Set variables the legacy pages expect
        $no_refresh = false;
        $init_modules = ['web', 'auth'];
        require base_path('includes/init.php');

        ob_start();
        require $file;
        $html = ob_get_clean();

        if (isset($pagetitle) && is_array($pagetitle)) {
            $title = e(implode(' - ', $pagetitle));
            $html .= "<script type=\"text/javascript\">\ndocument.title = '$title';\n</script>";
        }

        return response()->view('telequill.legacy-page', [
            'content' => $html,
            'refresh' => $no_refresh ? 0 : LibrenmsConfig::get('page_refresh'),
        ]);
    }
}
