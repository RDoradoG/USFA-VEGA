<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Services\EcovirService;
use Carbon\Carbon;

use App\Http\Controllers\PagoController;

#[Signature('sync:pagos {fecha? : Fecha de sincronización (YYYY-MM-DD)}')]
#[Description('Sincroniza los pagos con el sistema de la USFA')]
class SyncPagos extends Command
{
    /**
     * Nombre y argumentos del comando.
     */
    protected $signature = 'sync:pagos {fecha? : Fecha de sincronización (YYYY-MM-DD)}';

     /**
     * Descripción del comando.
     */
    protected $description = 'Sincroniza los pagos con el sistema de la USFA';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $syncService = new EcovirService();

        $date = $this->argument('fecha') ?? now('America/La_Paz')->subDay()->toDateString();

        // Validar formato y fecha
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $date)->format('Y-m-d');
        } catch (\Exception $e) {
            $this->error('Fecha inválida. Utiliza el formato YYYY-MM-DD.');
            return Command::FAILURE;
        }

        $this->info('Iniciando sincronización de pagos (' . $date . ')...');
        $this->info('Obteniendo Pagos...');

        $syncService->setQueryString(['fecha' => $date]);
        $payments_response = $syncService->sync(EcovirService::PAYMENTS_KEY);

        if ($payments_response['success']) {
            $this->info('Sincronizando pagos...');

            $controller = new PagoController();
            $total = count($payments_response['data']);
            $payments = [];

            $this->info("Total de pagos: {$total}");
            $this->output->progressStart($total);

            foreach ($payments_response['data'] as $payment) {
                $payments[] = $controller->sync($payment, $payments, $date);

                $this->output->progressAdvance();
            }

            $this->output->progressFinish();
            $this->info('Sincronización completada.');
            $this->info('Pagos del día (ids): ' . json_encode($payments));

            return Command::SUCCESS;
        } else {

            $this->info('ERROR! Obteniendo Pagos...');
            $this->info($payments_response['message']);

            return Command::FAILURE;
        }
    }
}
