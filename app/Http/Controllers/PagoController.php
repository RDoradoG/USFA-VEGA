<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Lead;
use App\Models\Pago;
use App\Models\Estudiante;
use App\Models\SeguimientoEstudiante;
use App\Models\HistoryLead;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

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

    private const TIMEZONE = 'America/La_Paz';

    public function syncPayments(Request $request)
    {
        set_time_limit(600);

        $user = Auth::user();
        if (!in_array($user->rol, ['JEFE', 'SUPERADMIN'])) abort(403);

        $validated = $request->validate(['date' => 'required|date']);

        try {
            return response()->json($this->executePaymentsSync($validated['date']));
        } catch (Throwable $e) {
            Log::error('Error ejecutando sync:pagos', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error ejecutando la sincronización.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function executePaymentsSync(string $date)
    {
        $output = new BufferedOutput();

        $exitCode = Artisan::call('sync:pagos ' . $date, [], $output);

        return [
            'success' => $exitCode === 0,
            'exit_code' => $exitCode,
            'output' => $output->fetch(),
        ];
    }

    public function sync(array $payment, array $previous_ids_payaments, string $fecha_pago)
    {
        $idPersona = isset($payment['cuf_id']) ? $payment['cuf_id'] : $payment['idPersona'];
        // Verificar que ya existe
        $pago = Pago::where('monto', $payment['monto'])
            ->where('numero_factura', $payment['numero_factura'])
            ->where('idPersona', $idPersona)
            ->whereNotIn('id', $previous_ids_payaments)
            ->first();

        if (is_null($pago)) {
            //guardar y regresar nuevo id
            $new_pago = $this->processPayment($payment, $fecha_pago);
            return $new_pago->id;
        } else {
            //devlolver id encontrado
            return $pago->id;
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->validation, $this->messages);
        $pago = $this->processPayment($validated, now(self::TIMEZONE)->toDateString());

        return response()->json($pago);
    }

    private function processPayment(array $validated, string $fecha_pago) 
    {
        $validated['lead_id'] = null;
        $validated['fecha_pago'] = $fecha_pago;

        //to delete after changes
        $validated['idPersona'] = isset($validated['cuf_id']) ? $validated['cuf_id'] : $validated['idPersona'];

        $this->renewStudentFollowUp($validated['idPersona']);

        if (! empty($validated['idReserva'])) {
            $lead = Lead::where('id_reserva', $validated['idReserva'])->first();
            if (!is_null($lead)) {
                $validated['lead_id'] = $lead->id;
                $this->registerLead($lead, $validated['monto_total'] ?? null);
            }
        }


        return Pago::create($validated);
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
