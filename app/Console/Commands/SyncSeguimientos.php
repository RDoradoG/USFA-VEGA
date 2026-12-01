<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use App\Http\Controllers\AbandonoDesercionController;

use Illuminate\Support\Facades\File;

#[Signature('sync:seguimientos')]
#[Description('Sincroniza los estudiantes, abandonos y deserciones con el sistema de la USFA')]
class SyncSeguimientos extends Command
{
    /**
     * Nombre y argumentos del comando.
     */
    protected $signature = 'sync:seguimientos';

     /**
     * Descripción del comando.
     */
    protected $description = 'Sincroniza los estudiantes, abandonos y deserciones con el sistema de la USFA';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $comandos = [
            'sync:estudiantes',
            'sync:abandonos',
            'sync:deserciones',
        ];

        $this->info("Borrando los abandonos y deserciones sin acciones.");

        $abandono_desercion = new AbandonoDesercionController();
        $abandono_desercion->deleteNewFollowUps();

        //Empty file
        $path = storage_path(AbandonoDesercionController::ID_FILE);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, '');

        foreach ($comandos as $comando) {
            $this->info("Ejecutando: {$comando}");

            $result = $this->call($comando);

            if ($result !== Command::SUCCESS) {
                $this->error("Falló el comando: {$comando}");

                return Command::FAILURE;
            }

            $this->info("Finalizado: {$comando}");
        }

        $this->info('Todas las sincronizaciones finalizaron correctamente.');

        $updated = $abandono_desercion->putComplete();

        $this->info('Todos los casos recuperados fueron completados (' . $updated . ').');

        return Command::SUCCESS;
    }
}
