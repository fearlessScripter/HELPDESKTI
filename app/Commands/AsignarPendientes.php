<?php

namespace App\Commands;

use App\Libraries\AsignadorTickets;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark tickets:asignar-pendientes [--dry-run] [--nivel=N]
 *
 * Asigna automáticamente todos los tickets Pendientes sin técnico, respetando
 * el nivel de cada ticket, la disponibilidad del técnico y su capacidad.
 *
 * Con --dry-run solo muestra la propuesta (no escribe nada en la base).
 */
class AsignarPendientes extends BaseCommand
{
    protected $group       = 'HelpDesk';
    protected $name        = 'tickets:asignar-pendientes';
    protected $description = 'Asigna automáticamente los tickets Pendientes sin técnico (use --dry-run para simular).';
    protected $usage       = 'tickets:asignar-pendientes [--dry-run] [--nivel=1|2|3]';
    protected $options     = [
        '--dry-run' => 'Solo muestra la propuesta, sin modificar la base de datos.',
        '--nivel'   => 'Limita la asignación a un nivel de soporte (1, 2 o 3).',
    ];

    public function run(array $params)
    {
        $dryRun = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $nivel  = CLI::getOption('nivel');
        $nivel  = in_array((int)$nivel, [1, 2, 3], true) ? (int)$nivel : null;

        $asignador = new AsignadorTickets();
        $resultado = $asignador->asignarPendientes(1, $dryRun, $nivel);

        $alcance = $nivel !== null ? "N{$nivel}" : 'todos los niveles';

        if ($dryRun) {
            CLI::write('SIMULACIÓN (no se modificó nada) — ' . $alcance, 'yellow');
        } else {
            CLI::write('Asignación aplicada — ' . $alcance, 'green');
        }

        CLI::write('Se pueden asignar: ' . $resultado['asignados'], 'green');
        CLI::write('Sin candidatos:    ' . $resultado['sin_candidatos'], $resultado['sin_candidatos'] > 0 ? 'red' : 'white');
        if (!$dryRun) {
            CLI::write('Errores:           ' . $resultado['errores'], $resultado['errores'] > 0 ? 'red' : 'white');
        }

        CLI::newLine();
        CLI::write('Detalle:', 'yellow');

        foreach ($resultado['detalle'] as $fila) {
            $ticket  = $fila['ticket'] ?? [];
            $codigo  = $ticket['codigo_ticket'] ?? ('#' . ($ticket['id_ticket'] ?? '?'));
            $nivelT  = (int)($fila['nivel'] ?? ($ticket['nivel_actual'] ?? 1));
            $tecnico = $fila['tecnico']['nombre_completo'] ?? null;

            if ($tecnico !== null) {
                CLI::write("  {$codigo} · N{$nivelT} → {$tecnico}", 'green');
            } else {
                CLI::write("  {$codigo} · N{$nivelT} → sin candidatos (queda Pendiente)", 'red');
            }
        }

        CLI::newLine();
        return EXIT_SUCCESS;
    }
}
