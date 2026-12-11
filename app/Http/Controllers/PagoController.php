<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Lead;
use App\Models\Pago;
use App\Models\Estudiante;
use App\Models\SeguimientoEstudiante;
use App\Models\HistoryLead;

class PagoController extends Controller
{
    private $validation = [
        'idReserva' => 'nullable|numeric',
        'monto' => 'required|numeric',
        'numero_factura' => 'required|string',
        'idPersona' => 'nullable|string',
        'cuf_id' => 'nullable|string',
        'monto_total' => 'nullable|numeric'
    ];

    private $messages = [
        'monto.required' => 'El monto es obligatorio.',
        'numero_factura.required' => 'el número de factura es obligatorio.'
    ];

    public function store(Request $request)
    {
        $validated = $request->validate($this->validation, $this->messages);
        $validated['lead_id'] = null;

        $validated['idPersona'] = isset($validated['cuf_id']) ? $validated['cuf_id'] : $validated['idPersona'];

        $this->renewStudentFollowUp($validated['idPersona']);


        if (! empty($validated['idReserva'])) {
            $lead = Lead::where('id_reserva', $validated['idReserva'])->firstOrFail();
            $validated['lead_id'] = $lead->id;

            $this->registerLead($lead, $validated['monto_total'] ?? null);
        }


        $pago = Pago::create($validated);

        return response()->json($pago);
    }

    /**
     * Reactivar seguimiento del estudiante.
     */
    private function renewStudentFollowUp($idPersona): void
    {
        if (empty($idPersona)) return;

        $estudiante = Estudiante::where('id_persona', $idPersona)->first();

        if (!$estudiante) return;

        $seguimientoEstudiante = SeguimientoEstudiante::where('estudiante_id', $estudiante->id)
                                        ->where('seguimiento_estado_id', SeguimientoEstudiante::STATE_LOST_ID)
                                        ->first();

        if (! is_null($seguimientoEstudiante)) {
            $seguimientoEstudiante->update([
                'seguimiento_estado_id' => SeguimientoEstudiante::STATE_COMPLETE_ID
            ]);

            HistoryLead::create([
                'usuario_id' => 1,
                'seguimiento_estudiante_id' => $seguimientoEstudiante->id,
                'mensaje' => 'Usuario API modificó el estado a completado.'
            ]);
        }
    }

    /**
     * Actualizar información del lead y registrar historial.
     */
    private function registerLead(Lead $lead, $montoTotal): void
    {
        $updates = [];

        if (!empty($montoTotal)) $updates['monto_inscripcion'] = $montoTotal;

        if ($lead->estado_id != Lead::STATE_REGISTERED_ID) {
            $updates['estado_id'] = Lead::STATE_REGISTERED_ID;

            HistoryLead::create([
                'usuario_id' => 1,
                'lead_id' => $lead->id,
                'mensaje' => 'Usuario API modificó el estado a inscrito.'
            ]);
        }

        if (!empty($updates)) $lead->update($updates);
    }
}
