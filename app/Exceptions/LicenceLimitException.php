<?php

namespace App\Exceptions;

use App\Http\Interfaces\ToastInterface;
use Illuminate\Http\Request;

/** Adding a user or switch would go over (or there is no valid) licence. */
class LicenceLimitException extends \Exception
{
    /** Web forms: back to the form with the reason; API / AJAX: JSON 403. */
    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->is('api/*') || $request->ajax()) {
            return response()->json(['status' => 'error', 'message' => $this->getMessage()], 403);
        }

        app(ToastInterface::class)->error($this->getMessage());

        return redirect()->back()->withInput($request->except(['password', 'new_password', 'new_password_confirmation']));
    }
}
