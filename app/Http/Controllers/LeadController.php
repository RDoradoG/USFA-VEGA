<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Sede;
use App\Models\Carrera;
use App\Models\Horario;
use App\Models\Estado;
use App\Models\User;
use App\Models\Fuente;
use App\Models\Promocion;
use App\Models\HistoryLead;
use App\Models\CarreraSimbolo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use libphonenumber\PhoneNumberUtil;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class LeadController extends Controller
{

    private $validation = [
        'nombre' => 'required|string|max:255',
        'apellidos' => 'required|string|max:255',
        'codigo_pais' => '',
        'celular' => '',
        'genero' => 'nullable|string',
        'ciudad' => 'nullable|string',

        'sede_id' => 'required|exists:sedes,id',
        'carrera_id' => 'nullable|exists:carreras,id',
        'horario_id' => 'nullable|exists:horarios,id',

        'estado_id' => 'required|exists:estados,id',
        'usuario_id' => 'nullable|exists:usuarios,id',
        'fuente_id' => 'required|exists:fuentes,id',
        'promocion_id' => 'nullable|exists:promociones,id',

        'interes_nivel' => 'required|in:Alto,Medio,Bajo',
        'observaciones' => 'nullable|string',

        'semestre' => 'nullable|string',
    ];

    private $messages = [
        'nombre.required' => 'El nombre es obligatorio.',
        'apellidos.required' => 'El apellido es obligatorio.',
        'celular.required' => 'El celular es obligatorio.',
        'celular.unique' => 'Ya existe un lead con este número de celular.',
        'sede_id.required' => 'La sede es obligatoria.',
        'estado_id.required' => 'El estado es obligatorio.',
        'fuente_id.required' => 'La fuente es obligatoria.',
        'interes_nivel.required' => 'El interes es obligatorio.'
    ];

    private const STATE_ID = 5;
    private const TEMPALTE_ROUTE = 'app/public/templates/leads.xlsx';

    private function getValidations(Request $request, $lead = null)
    {
        if (is_null($lead)) {
            $this->validation['celular'] = [
                'required',
                'string',
                'max:20',
                Rule::unique('leads')
                    ->where(function ($query) use ($request) {
                        return $query->where('codigo_pais', $request->codigo_pais);
                    })
            ];
        } else {
            $this->validation['celular'] = [
                'required',
                'string',
                'max:20',
                Rule::unique('leads')
                    ->ignore($lead->id)
                    ->where(function ($query) use ($request) {
                        return $query->where('codigo_pais', $request->codigo_pais);
                    })
            ];
        }

        return $this->validation;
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
        $interes = $request->get('interes', '');
        $fuente = $request->get('fuente', '');

        $fecha_desde = $request->get('fecha_desde', '');
        $fecha_hasta = $request->get('fecha_hasta', '');

        $user = Auth::user();

        $query = Lead::with([
            'sede',
            'carreraSimbolo.carrera',
            'horario',
            'estado',
            'usuario',
            'fuente'
        ]);

        // Si es asesor, solo ve sus leads
        if ($user->rol === 'ASESOR') {
            $query->where('usuario_id', $user->id);
        }

        if (!empty($filter)) {
            $filterStr = '%' . $filter . '%';

            $query->where(function ($q) use ($filterStr) {
                $q->where('nombre', 'like', $filterStr)
                ->orWhere('apellidos', 'like', $filterStr)
                ->orWhere('celular', 'like', $filterStr)
                ->orWhere('ciudad', 'like', $filterStr);
            });
        }

        // 🎯 Filtros específicos
        if (!empty($estado)) $query->where('estado_id', $estado);

        if (!empty($usuario)) $query->where('usuario_id', $usuario);

        if (!empty($interes)) $query->where('interes_nivel', $interes);

        if (!empty($fuente)) $query->where('fuente_id', $fuente);

        if (!empty($fecha_desde)) $query->where('fecha_registro', '>=', $fecha_desde);

        if (!empty($fecha_hasta)) $query->where('fecha_registro', '<=', $fecha_hasta);

        switch ($orderBy) {
            case 'carrera':
                $query->leftJoin('carrera_simbolos', 'leads.carrera_simbolo_id', '=', 'carrera_simbolos.id')
                    ->Join('carreras', 'carrera_simbolos.carrera_id', '=', 'carreras.id')
                    ->orderBy('carreras.nombre', $orderDirection);
                break;

            case 'usuario':
                $query->leftJoin('usuarios', 'leads.usuario_id', '=', 'usuarios.id')
                    ->orderBy('usuarios.nombre', $orderDirection);
                break;

            case 'estado':
                $query->leftJoin('estados', 'leads.estado_id', '=', 'estados.id')
                    ->orderBy('estados.nombre', $orderDirection);
                break;

            default:
                $query->orderBy($orderBy, $orderDirection);
                break;
        }

        $query->select('leads.*');

        $leads = $query->paginate($perPage, ['*'], 'page', $page);

        return response()->json($leads);
    }

    public function index()
    {
        $user = Auth::user();
        
        return Inertia::render('Leads/Index', [
            'estados' => Estado::orderBy('orden')->get(),
            'usuarios' => ($user->rol === 'ASESOR') ? [] : User::where('rol', '!=', 'SUPERADMIN')->get(),
            'fuentes' => Fuente::all(),
            'auth' => [
                'user' => $user
            ]
        ]);
    }

    public function create()
    {
        return Inertia::render('Leads/Create', [
            'sedes' => Sede::all(),
            'carreras' => Carrera::all(),
            'horarios' => Horario::all(),
            'estados' => Estado::where('id', '!=', 6)->orderBy('orden')->get(),
            'usuarios' => User::where('activo', 1)->where('rol', '!=', 'SUPERADMIN')->get(),
            'fuentes' => Fuente::all(),
            'codigos_pais' => $this->getListCodes(),
            'promociones' => Promocion::all(),
            'semestres' => $this->getFutureSemester()
        ]);
    }

    
    public function store(Request $request)
    {
        $validated = $request->validate($this->getValidations($request), $this->messages);

        if (Auth::user()->rol !== 'JEFE') $validated['usuario_id'] = Auth::user()->id;

        if (empty($validated['codigo_pais'])) $validated['codigo_pais'] = '591';

        $validated['fecha_registro'] = now();
        $validated['ultimo_contacto'] = now();

        $validated['carrera_simbolo_id'] = $this->getCarreraSimboloId($validated['carrera_id']);

        $lead = Lead::create($validated);

        HistoryLead::create([
            'usuario_id' => Auth::user()->id,
            'lead_id' => $lead->id,
            'mensaje' => Auth::user()->nombre . ' creó el nuevo lead.'
        ]);

        return redirect()->route('leads.index')->with('success', 'Lead creado');
    }

    public function edit(Lead $lead)
    {
        return Inertia::render('Leads/Edit', [
            'lead' => $lead->load([
                'sede',
                'carreraSimbolo.carrera',
                'horario',
                'estado',
                'usuario',
                'fuente',
                'seguimientos.usuario'
            ]),
            'sedes' => Sede::all(),
            'carreras' => Carrera::where('activo', 1)->get(),
            'horarios' => Horario::all(),
            'estados' => Estado::orderBy('orden')->get(),
            'usuarios' => User::where('activo', 1)->where('rol', '!=', 'SUPERADMIN')->get(),
            'fuentes' => Fuente::all(),
            'codigos_pais' => $this->getListCodes(),
            'promociones' => Promocion::all(),
            'history_lead' => HistoryLead::where('lead_id', $lead->id)->orderBy('created_at', 'asc')->get(),
            'semestres' => $this->getFutureSemester($lead->semestre)
        ]);
    }

    public function getRecordsApi(Request $request)
    {
        return response()->json(Lead::get());
    }

    public function updateApi(Request $request, int $id)
    {
        $lead = Lead::where('id', $id)->firstOrFail();

        $changes = [];
        $messages = [];

        /*
        |--------------------------------------------------------------------------
        | Campos simples
        |--------------------------------------------------------------------------
        */
        $simpleFields = [
            'nombre'       => 'el nombre',
            'apellidos'    => 'los apellidos',
            'codigo_pais'  => 'el código de país',
            'celular'      => 'el celular',
            'ciudad'       => 'la ciudad',
        ];

        foreach ($simpleFields as $field => $label) {
            if ($request->filled($field)) {
                $changes[$field] = $request->input($field);
                $messages[] = "{$label} a {$request->input($field)}";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Género
        |--------------------------------------------------------------------------
        */
        if ($request->filled('genero')) {
            $generosValidos = ['Masculino', 'Femenino'];

            if (in_array($request->input('genero'), $generosValidos, true)) {
                $changes['genero'] = $request->input('genero');

                $messages[] = 'el género a ' . $request->input('genero');
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Carrera
        |--------------------------------------------------------------------------
        */
        if ($request->filled('carrera')) {
            $carreraSimbolo = CarreraSimbolo::where(
                'external_id',
                $request->input('carrera')
            )->firstOrFail();

            $changes['carrera_simbolo_id'] = $carreraSimbolo->id;

            $carrera = Carrera::where('id', $carreraSimbolo->carrera_id)->firstOrFail();

            $messages[] = "la carrera a {$carrera->nombre}";
        }

        /*
        |--------------------------------------------------------------------------
        | Relaciones
        |--------------------------------------------------------------------------
        */
        $relations = [
            'sede' => [
                'model' => Sede::class,
                'column' => 'external_id',
                'lead_column' => 'sede_id',
                'label' => 'la sede',
                'display' => 'nombre',
            ],
            'horario' => [
                'model' => Horario::class,
                'column' => 'nombre',
                'lead_column' => 'horario_id',
                'label' => 'el horario',
                'display' => 'nombre',
            ],
            'fuente' => [
                'model' => Fuente::class,
                'column' => 'nombre',
                'lead_column' => 'fuente_id',
                'label' => 'la fuente',
                'display' => 'nombre',
            ],
        ];

        foreach ($relations as $field => $config) {
            if (!$request->filled($field)) {
                continue;
            }

            $model = $config['model'];

            $relation = $model::where(
                $config['column'],
                $request->input($field)
            )->firstOrFail();

            $changes[$config['lead_column']] = $relation->id;

            $messages[] = "{$config['label']} a {$relation->{$config['display']}}";
        }

        /*
        |--------------------------------------------------------------------------
        | Actualizar Lead
        |--------------------------------------------------------------------------
        */

        if (!empty($changes)) {
            $lead->update($changes);

            HistoryLead::create([
                'usuario_id' => 1,
                'lead_id' => $lead->id,
                'mensaje' => 'Usuario API modificó ' . implode(', ', $messages) . '.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead actualizado.',
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        $user = Auth::user();

        if ($user->rol === 'ASESOR' && $lead->usuario_id != $user->id) {
            abort(403);
        }

        $validated = $request->validate($this->getValidations($request, $lead), $this->messages);

        $mensajes = [];
        $last_state = $lead->estado_id;

        $validated['carrera_simbolo_id'] = $this->getCarreraSimboloId($validated['carrera_id']);

        if ($lead->estado_id != $validated['estado_id']) $mensajes[] = 'el estado a ' . Estado::where('id', $validated['estado_id'])->firstOrFail()->nombre;
        if ($lead->usuario_id != $validated['usuario_id']) $mensajes[] = 'el asesor a ' . User::where('id', $validated['usuario_id'])->firstOrFail()->nombre;
        if ($lead->fuente_id != $validated['fuente_id']) $mensajes[] = 'la fuente a ' . Fuente::where('id', $validated['fuente_id'])->firstOrFail()->nombre;
        if ($lead->interes_nivel != $validated['interes_nivel']) $mensajes[] = 'el nivel de interés a ' . $validated['interes_nivel'];
        if ($lead->promocion_id != $validated['promocion_id']) $mensajes[] = 'la promoción a ' . Promocion::where('id', $validated['promocion_id'])->firstOrFail()->nombre;
        if ($lead->sede_id != $validated['sede_id']) $mensajes[] = 'la sede a ' . Sede::where('id', $validated['sede_id'])->firstOrFail()->nombre;
        if ($lead->carrera_simbolo_id != $validated['carrera_simbolo_id']) $mensajes[] = 'la carrera a ' . Carrera::where('id', $validated['carrera_id'])->firstOrFail()->nombre;
        if ($lead->horario_id != $validated['horario_id']) $mensajes[] = 'el horario a ' . Horario::where('id', $validated['horario_id'])->firstOrFail()->nombre;
        if ($lead->ciudad != $validated['ciudad']) $mensajes[] = 'la ciudad a ' . $validated['ciudad'];
        if ($lead->semestre != $validated['semestre']) $mensajes[] = 'el semestre a ' . $validated['semestre'];
    
        $lead->update($validated);

        HistoryLead::create([
            'usuario_id' => Auth::user()->id,
            'lead_id' => $lead->id,
            'mensaje' => Auth::user()->nombre . ' modificó ' . implode(', ', $mensajes) . '.'
        ]);

        //API
        if ($lead->estado_id == self::STATE_ID) {
            $last_names = $lead->apellidos;
            $genre = $lead->genero == 'Masculino' ? true : false;
            $id_sede = Sede::where('id', $lead->sede_id)->firstOrFail()->external_id;
            $id_carrera = CarreraSimbolo::where('id', $lead->carrera_simbolo_id)->firstOrFail()->external_id;

            $promocion = Promocion::where('id', $lead->promocion_id)->first();

            $response = $this->sendToPay($last_names, $lead->nombre, $genre, $id_sede, $id_carrera, $promocion);

            if ($response['Estado'] == 1) {
                $lead->update(['id_reserva' => $response['Datos']['IdReserva']]);
                //Create Student -- maybe
                return redirect()->route('leads.index')->with('success', 'Lead actualizado');
            } else {
                $lead->update(['estado_id' => $last_state]);
                return redirect()->back()->with('error', 'No se pudo mandar a caja.');
            }
        }

        return redirect()->route('leads.index')->with('success', 'Lead actualizado');
    }

    private function getPromocionData(Promocion $promocion) {
        if (is_null($promocion)) {
            return null;
        } else {
            return [
                'Nombre' => $promocion->nombre,
                'Beca' => $promocion->beca
            ];
        }
    }

    private function sendToPay($last_names, $names, $genre, $id_sede, $id_carrera, ?Promocion $promocion) {
        $response = Http::withBasicAuth(
                config('services.ecovir.user'),
                config('services.ecovir.pass')
            )
            ->withoutVerifying()
            ->post('https://ecovir.usfa.edu.bo:49233/api/adhesion/new', [
                'Apellidos' => $last_names,
                'Nombres' => $names,
                'Sexo' => $genre,
                'IdSede' => $id_sede,
                'IdCarrera' => $id_carrera,
                'Promocion' => $this->getPromocionData($promocion)
            ]
        );

        return $response->json();
    }

    public function destroy(Lead $lead)
    {
        if (Auth::user()->rol !== 'JEFE' && Auth::user()->rol !== 'SUPERADMIN') {
            abort(403);
        }

        $lead->delete();

        return redirect()->back()->with('success', 'Lead eliminado');
    }

    private function getListCodes()
    {
        $phoneUtil = PhoneNumberUtil::getInstance();

        $regiones = $phoneUtil->getSupportedRegions();

        $codigos = [];

        foreach ($regiones as $region) {
            $codigo = $phoneUtil->getCountryCodeForRegion($region);

            $codigos[] = [
                'value' => $region . ' (' . $codigo . ')',   // Ej: BO, AR, US
                'id' => strval($codigo)    // Ej: 591, 54, 1
            ];
        }

        // Opcional: eliminar duplicados (varios países comparten código, ej: +1)
        $codigosUnicos = collect($codigos)
            ->unique('id')
            ->values();

        return $codigosUnicos;
    }

    public function uploadCSV(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:csv,txt|max:2048'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Archivo inválido',
                'errors' => $validator->errors()
            ], 422);
        }

        $file = $request->file('file');

        $created = 0;
        $row_errors = [];

        if (($handle = fopen($file->getRealPath(), 'r')) !== false) {

            $header = fgetcsv($handle);
            $row_i = 1;
            
            while (($row = fgetcsv($handle)) !== false) {

                try {
                    $this->saveNewCSVRow($row);
                    $created++;
                } catch (\Throwable $e) {
                    $row_errors[] = [
                        'row' => $row_i,
                        'data' => $row,
                        'error' => $e->getMessage()
                    ];
                }

                $row_i++;
            }

            fclose($handle);
        }

        return response()->json([
            'success' => 'Proceso terminado',
            'created' => $created,
            'row_errors' => $row_errors
        ]);
    }

    private function saveNewCSVRow($row) {
        $nombre = $row[0] ?? null;
        $apellidos = $row[1] ?? null;
        $codigo_pais = $row[2] ?? '591';
        $celular = $row[3] ?? null;
        $genero = $row[4] ?? null;
        $ciudad = $row[5] ?? null;

        $sede_name = $row[6] ?? null;
        $carrera_name = $row[7] ?? null;
        $horario_name = $row[8] ?? null;
        $estado_name = $row[9] ?? null;
        $fuente_name = $row[10] ?? null;
        $promocion_name = $row[11] ?? null;

        $interes_nivel = $row[12] ?? null;

        $fecha_registro = $row[13] ?? now();
        $ultimo_contacto = $row[14] ?? now();

        $observaciones = $row[15] ?? null;

        $carreraSimbolo = null;

        if (empty($nombre)) throw new \Exception("Nombre vacío");
        if (empty($apellidos)) throw new \Exception("Apellidos vacio");
        if (empty($celular)) throw new \Exception("Celular vacío");

        $existe = Lead::where('celular', $celular)
                    ->where('codigo_pais', $codigo_pais)
                    ->exists();

        if ($existe) {
            throw new \Exception("Lead duplicado");
        }

        try {
            $fecha_registro = Carbon::parse($fecha_registro)->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            throw new \Exception("Fecha registro inválida");
        }

        try {
            $ultimo_contacto = Carbon::parse($ultimo_contacto)->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            throw new \Exception("Fecha último contacto inválida");
        }

        $sede = Sede::where('nombre', $sede_name)->first();
        $carrera = Carrera::where('nombre', $carrera_name)->first();

        if (!is_null($carrera)) $carreraSimbolo = CarreraSimbolo::where('carrera_id', $carrera->id)->where('activo', 1)->first();

        $horario = Horario::where('nombre', $horario_name)->first();
        $estado = Estado::where('nombre', $estado_name)->first();
        $fuente = Fuente::where('nombre', $fuente_name)->first();
        $promocion = Promocion::where('nombre', $promocion_name)->first();

        if (is_null($sede)) throw new \Exception("No existe la sede");
        if (is_null($estado)) throw new \Exception("No existe el estado");
        if (is_null($fuente)) throw new \Exception("No existe la fuente");
        if ($interes_nivel != 'Alto' && $interes_nivel != 'Medio' && $interes_nivel != 'Bajo') throw new \Exception("No existe el nivel de interes");
        if ($genero != 'Masculino' && $genero != 'Femenino') throw new \Exception("Genero erroneo");

        $sede_id = $sede->id;
        $carreraSimbolo_id = is_null($carreraSimbolo) ? null : $carreraSimbolo->id;
        $horario_id = is_null($horario) ? null : $horario->id;
        $estado_id = $estado->id;
        $fuente_id = $fuente->id;
        $promocion_id = is_null($promocion) ? null : $promocion->id;

        Lead::create([
            'nombre' => $nombre,
            'apellidos' => $apellidos,
            'codigo_pais' => $codigo_pais,
            'celular' => $celular,
            'genero' => $genero,
            'ciudad' => $ciudad,

            'sede_id' => $sede_id,
            'carrera_simbolo_id' => $carreraSimbolo_id,
            'horario_id' => $horario_id,
            'estado_id' => $estado_id,
            'fuente_id' => $fuente_id,
            'promocion_id' => $promocion_id,

            'interes_nivel' => $interes_nivel,
            'fecha_registro' => $fecha_registro,
            'ultimo_contacto' => $ultimo_contacto,
            'observaciones' => $observaciones,
        ]);

    }

    private function getCarreraSimboloId(int $carrera_id) {
        return CarreraSimbolo::where('carrera_id', $carrera_id)->where('activo', 1)->firstOrFail()->id;
    }


    public function downloadTemplate() {
        $filePath = storage_path(self::TEMPALTE_ROUTE);

        abort_unless(
            file_exists($filePath) && is_readable($filePath),
            404,
            'No se encuentra la plantilla o no se puede leer.'
        );

        return response()->download(
            $filePath,
            'leads.xlsx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }

    private function getFutureSemester($startSemester = null, $number = 3, $sep = '/')
    {
        $today = Carbon::now();
        $currentSemester = $today->month <= 6 ? 1 : 2;
        $currentYear = $today->year;

        if (is_null($startSemester)) {
            $semester = $currentSemester;
            $year = $currentYear;
        } else {
            [$semester, $year] = explode($sep, $startSemester);
        }

        // Semestre límite: 4 semestres después del actual
        $endYear = $currentYear;
        $endSemester = $currentSemester;

        for ($i = 0; $i < $number; $i++) {
            if ($endSemester == 1) {
                $endSemester = 2;
            } else {
                $endSemester = 1;
                $endYear++;
            }
        }

        //verificar el menor 
        if ($currentYear < $year) {
            $year = $currentYear;
            $semester = $currentSemester;
        } elseif ($currentYear == $year && $semester < $currentSemester) {
            $semester = $currentSemester;
        }

        $semesters = [];

        while ($year < $endYear ||
                ($year == $endYear && $semester <= $endSemester)) {

            $semesterAdd = "{$semester}{$sep}{$year}";
            $semesters[] = [
                'id' => $semesterAdd,
                'nombre' => $semesterAdd
            ];

            if ($semester == 1) {
                $semester = 2;
            } else {
                $semester = 1;
                $year++;
            }
        }

        return $semesters;
    }
}