<?php

namespace App\Console\Commands;

use App\Enums\MetodoIa;
use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;
use App\Services\Rag\Evaluacion\ExperimentoRagService;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class EjecutarExperimentoRag extends Command
{
    protected $signature = 'rag:experiment
        {--metodo=* : Métodos a ejecutar: Asistente_RAG, LLM_Sin_Contexto, Recuperacion_KB (se puede repetir o separar con comas)}
        {--casos= : Lista de IDs de casos separada por comas (por defecto, los 30)}
        {--intentos=3 : Número máximo de intentos por caso y método ante errores del LLM}
        {--espera-ms=1500 : Espera base en milisegundos entre reintentos (crece linealmente)}
        {--repeticiones=1 : Repeticiones por caso y método}
        {--pausa-ms=250 : Pausa en milisegundos entre llamadas consecutivas}
        {--run-id= : Identificador de la ejecución}
        {--salida= : Directorio de salida para resultados.json y resultados.csv}
        {--permitir-corpus-mixto : Permite ejecutar aunque existan artículos fuera del corpus de evaluación}';

    protected $description = 'Ejecuta el experimento comparativo RAG vs LLM sin contexto y exporta resultados JSON/CSV';

    public function handle(ExperimentoRagService $experimento, DatasetEvaluacionRag $dataset): int
    {
        try {
            $metodos = $this->resolverMetodos();
            $casos = $this->resolverCasos();

            $this->info('Experimento RAG — métodos: '.implode(', ', array_map(fn (MetodoIa $m): string => $m->value, $metodos)));
            $this->line('Dataset: '.$dataset->validar()['casos'].' casos versionados; prompt ciego (sin clasificación actual).');

            $salida = $experimento->ejecutar(
                metodos: $metodos,
                casosFiltro: $casos,
                intentos: (int) $this->option('intentos'),
                esperaMs: (int) $this->option('espera-ms'),
                repeticiones: (int) $this->option('repeticiones'),
                pausaMs: (int) $this->option('pausa-ms'),
                runId: $this->option('run-id') ?: null,
                directorioSalida: $this->option('salida') ?: null,
                permitirCorpusMixto: (bool) $this->option('permitir-corpus-mixto'),
                progreso: function (array $fila, int $indice, int $total): void {
                    $estado = $fila['estado'] === 'exitosa' ? 'OK' : 'ERROR';
                    $fuentes = count($fila['fuentes']);
                    $intento = $fila['intentos_realizados'] > 1 ? ' intentos='.$fila['intentos_realizados'] : '';
                    $detalle = $fila['estado'] === 'exitosa'
                        ? "{$fuentes} fuente(s)"
                        : mb_strimwidth((string) $fila['error_mensaje'], 0, 120, '…');

                    $this->line(sprintf(
                        '[%d/%d] %s %s rep=%d %s (%d ms%s) %s',
                        $indice,
                        $total,
                        $fila['caso_id'],
                        $fila['metodo'],
                        $fila['repeticion'],
                        $estado,
                        $fila['tiempo_procesamiento_ms'],
                        $intento,
                        $detalle
                    ));
                },
            );
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error('Error inesperado durante el experimento: '.$exception->getMessage());

            return self::FAILURE;
        }

        $filas = [];

        foreach ($salida['manifest']['resumen']['por_metodo'] as $resumen) {
            $filas[] = [
                $resumen['metodo'],
                $resumen['total'],
                $resumen['exitosas'],
                $resumen['errores'],
                $resumen['con_fuentes'],
                $resumen['tiempo_promedio_ms'],
                $resumen['tokens_entrada_total'],
                $resumen['tokens_salida_total'],
                implode(', ', $resumen['modelos']),
            ];
        }

        $this->newLine();
        $this->table(
            ['Método', 'Total', 'Exitosas', 'Errores', 'Con fuentes', 'Latencia media (ms)', 'Tokens entrada', 'Tokens salida', 'Modelos'],
            $filas
        );
        $this->info('Run ID: '.$salida['manifest']['run_id']);
        $this->line('JSON: '.$salida['json']);
        $this->line('CSV:  '.$salida['csv']);

        return self::SUCCESS;
    }

    /**
     * @return list<MetodoIa>
     */
    private function resolverMetodos(): array
    {
        $opciones = (array) $this->option('metodo');
        $valores = [];

        foreach ($opciones as $opcion) {
            foreach (explode(',', (string) $opcion) as $valor) {
                $valor = trim($valor);

                if ($valor !== '') {
                    $valores[] = $valor;
                }
            }
        }

        if ($valores === []) {
            $valores = array_map(fn (MetodoIa $metodo): string => $metodo->value, [
                MetodoIa::AsistenteRag,
                MetodoIa::LlmSinContexto,
                MetodoIa::RecuperacionKb,
            ]);
        }

        $metodos = [];

        foreach (array_values(array_unique($valores)) as $valor) {
            $metodo = MetodoIa::tryFrom($valor);

            if ($metodo === null) {
                throw new RuntimeException(
                    "Método no válido: {$valor}. Use Asistente_RAG, LLM_Sin_Contexto o Recuperacion_KB."
                );
            }

            $metodos[] = $metodo;
        }

        return $metodos;
    }

    /**
     * @return list<string>|null
     */
    private function resolverCasos(): ?array
    {
        $opcion = trim((string) $this->option('casos'));

        if ($opcion === '') {
            return null;
        }

        return array_values(array_filter(array_map('trim', explode(',', $opcion))));
    }
}
