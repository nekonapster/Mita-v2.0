<?php

namespace App\Http\Controllers;

use App\Services\DangerZone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DangerZoneController extends Controller
{
    public function show(Request $request, DangerZone $zone)
    {
        abort_unless(DangerZone::allows($request->user()), 403);

        return view('admin.danger-zone', ['state' => $zone->state()]);
    }

    public function update(Request $request, DangerZone $zone)
    {
        abort_unless(DangerZone::allows($request->user()), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(['suspender', 'reanudar', 'vaciar'])],
            'password' => ['required', 'string', 'current_password'],
            'confirmation' => ['exclude_unless:action,vaciar', 'required', 'string', Rule::in(['confirmar vaciado'])],
        ], [
            'password.current_password' => 'La contraseña no es correcta.',
            'confirmation.required' => 'Escribí confirmar vaciado.',
            'confirmation.in' => 'La frase debe ser confirmar vaciado.',
        ]);

        $message = $zone->execute($data['action'], $request->user(), $request->session()->getId());

        return to_route('admin.danger-zone.show')->with('success', $message);
    }
}
