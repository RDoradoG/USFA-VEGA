<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

use App\Models\SeguimientoEstudiante;
use App\Models\CarreraSimbolo;
use App\Models\Sede;
use App\Models\SeguimientoEstado;
use App\Models\User;
use App\Models\SeguimientoTipo;
use App\Models\HistoryLead;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class SeguimientoEstudianteController extends Controller
{

    private $validation = [
        'seguimiento_estado_id' => 'required|exists:seguimiento_estados,id',
        'usuario_id' => 'nullable|exists:usuarios,id',
        'motivo' => 'nullable|string|max:255',
        'observaciones' => 'nullable|string|max:750'
    ];

    private $messages = [
        'seguimiento_estado_id.required' => 'El estado es obligatorio.'
    ];

    public function index()
    {
        $user = Auth::user();
        
        return Inertia::render('Dropoffs/Index', [
            'estados' => SeguimientoEstado::orderBy('orden')->get(),
            'usuarios' => ($user->rol === 'ASESOR') ? [] : User::where('rol', '!=', 'SUPERADMIN')->get(),
            'sedes' => Sede::where('activo', 1)->get(),
            'carreras' => CarreraSimbolo::with('carrera')->where('activo', 1)->get(),
            'seguimientoTipos' => SeguimientoTipo::all(),
            'auth' => [
                'user' => $user
            ]
        ]);
    }

    public function list(Request $request)
    {
  
        // Parámetros con valores por defecto
        $page = $request->get('page', 1);
        $perPage = $request->get('per_page', 10);
        $orderBy = $request->get('order_by', 'id');
        $orderDirection = $request->get('order_direction', 'asc');

        $filter = $request->get('filter', '');
        $estado = $request->get('estado', '');
        $usuario = $request->get('usuario', '');
        $sede = $request->get('sede', '');
        $carrera = $request->get('carrera', '');
        $seguimientoTipo = $request->get('seguimientoTipo', '');

        $fecha_desde = $request->get('fecha_desde', '');
        $fecha_hasta = $request->get('fecha_hasta', '');

        $user = Auth::user();

        $query = SeguimientoEstudiante::with([
            'abandonosDeserciones.seguimientoTipo',
            'seguimientoEstado',
            'usuario',
            'estudiante'
        ]);

        // Si es asesor, solo ve sus leads
        if ($user->rol === 'ASESOR') {
            $query->where('usuario_id', $user->id);
        }

        $query->Join('estudiantes', 'seguimiento_estudiantes.estudiante_id', '=', 'estudiantes.id');
        $query->Join('abandonos_deserciones', 'abandonos_deserciones.seguimiento_estudiante_id', '=', 'seguimiento_estudiantes.id');
        $query->Join('seguimiento_tipos', 'seguimiento_tipos.id', '=', 'abandonos_deserciones.seguimiento_tipo_id');
        $query->Join('sedes', 'sedes.id', '=', 'abandonos_deserciones.sede_id');
        $query->Join('carrera_simbolos', 'carrera_simbolos.id', '=', 'abandonos_deserciones.carrera_simbolo_id');

        if (!empty($filter)) {
            $filterStr = '%' . $filter . '%';

            $query->where(function ($q) use ($filterStr) {
                $q->where('estudiantes.nombres', 'like', $filterStr)
                ->orWhere('estudiantes.apellidos', 'like', $filterStr);
            });
        }

        if (!empty($seguimientoTipo)) {
            $query->where(function ($q) use ($seguimientoTipo) {
                $q->where('seguimiento_tipos.id', $seguimientoTipo);
            });
        }

        if (!empty($sede)) {
            $query->where(function ($q) use ($sede) {
                $q->where('sedes.id', $sede);
            });
        }

        if (!empty($carrera)) {
            $query->where(function ($q) use ($carrera) {
                $q->where('carrera_simbolos.id', $carrera);
            });
        }

        // 🎯 Filtros específicos
        if (!empty($estado)) $query->where('seguimiento_estado_id', $estado);

        if (!empty($usuario)) $query->where('usuario_id', $usuario);

        if (!empty($fecha_desde)) $query->where('ultimo_contacto', '>=', $fecha_desde);

        if (!empty($fecha_hasta)) $query->where('ultimo_contacto', '<=', $fecha_hasta);


        switch ($orderBy) {
            case 'usuario':
                $query->leftJoin('usuarios', 'seguimiento_estudiantes.usuario_id', '=', 'usuarios.id')
                    ->orderBy('usuarios.nombre', $orderDirection);
                break;

            case 'estado':
                $query->leftJoin('seguimiento_estados', 'seguimiento_estudiantes.seguimiento_estado_id', '=', 'seguimiento_estados.id')
                    ->orderBy('seguimiento_estados.nombre', $orderDirection);
                break;

            case 'nombre':
                $query->orderBy('estudiantes.nombres', $orderDirection);
                break;

            default:
                $query->orderBy($orderBy, $orderDirection);
                break;
        }

        $query->select('seguimiento_estudiantes.*');

        $dropoffs = $query->paginate($perPage, ['*'], 'page', $page);

        return response()->json($dropoffs);
    }

    public function edit(int $seguimientoEstudianteId)
    {
        return Inertia::render('Dropoffs/Edit', [
            'seguimiento_estudiante' => SeguimientoEstudiante::where('id', $seguimientoEstudianteId)->with([
                'abandonosDeserciones.seguimientoTipo',
                'abandonosDeserciones.sede',
                'abandonosDeserciones.carreraSimbolo.carrera',
                'abandonosDeserciones.seguimientoDeserciones.desercionTipo',
                'seguimientoEstado',
                'usuario',
                'estudiante',
                'seguimientos.usuario'
            ])->firstOrFail(),
            'estados' => SeguimientoEstado::orderBy('orden')->get(),
            'usuarios' => User::where('activo', 1)->where('rol', '!=', 'SUPERADMIN')->get(),
            'history_seguimiento_estudiante' => HistoryLead::where('seguimiento_estudiante_id', $seguimientoEstudianteId)->orderBy('created_at', 'asc')->get()
        ]);
    }

    public function update(Request $request, int $seguimientoEstudianteId)
    {
        $user = Auth::user();
        $seguimiento_estudiante= SeguimientoEstudiante::where('id', $seguimientoEstudianteId)->firstOrFail();

        if ($user->rol === 'ASESOR' && $seguimiento_estudiante->usuario_id != $user->id) abort(403);

        $validated = $request->validate($this->validation, $this->messages);
        $mensajes = [];

        if ($seguimiento_estudiante->seguimiento_estado_id != $validated['seguimiento_estado_id']) $mensajes[] = 'el estado a ' . SeguimientoEstado::where('id', $validated['seguimiento_estado_id'])->firstOrFail()->nombre;
        if ($seguimiento_estudiante->usuario_id != $validated['usuario_id']) $mensajes[] = 'el asesor a ' . User::where('id', $validated['usuario_id'])->firstOrFail()->nombre;
        
        $seguimiento_estudiante->update($validated);

        HistoryLead::create([
            'usuario_id' => Auth::user()->id,
            'seguimiento_estudiante_id' => $seguimiento_estudiante->id,
            'mensaje' => Auth::user()->nombre . ' modificó ' . implode(', ', $mensajes) . '.'
        ]);

        return redirect()->route('dropoffs.index')->with('success', 'Deserción/Abandono actualizado');
    }

    public function syncDropoffs(Request $request)
    {
        set_time_limit(600);
        
        $user = Auth::user();

        if (!in_array($user->rol, ['JEFE', 'SUPERADMIN'])) abort(403);

        try {
            return response()->json($this->executeDropoffsSync());
        } catch (Throwable $e) {
            Log::error('Error ejecutando sync:seguimientos', [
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

    private function executeDropoffsSync()
    {
        $output = new BufferedOutput();

        $exitCode = Artisan::call('sync:seguimientos', [], $output);

        return [
            'success' => $exitCode === 0,
            'exit_code' => $exitCode,
            'output' => $output->fetch(),
        ];
    }

}
