<?php

namespace App\Console\Commands;

use App\Modules\Results\Actions\ImportResultAreasAction;
use Illuminate\Console\Command;
use JsonException;

class ImportResultAreas extends Command
{
    protected $signature = 'results:import-areas {path? : Catalogue JSON; defaults to the bundled OCHA snapshot}';

    protected $description = 'Import stable Results geographic catalogue identities without modifying survey answers';

    public function handle(ImportResultAreasAction $action): int
    {
        $path = $this->argument('path') ?: database_path('data/results/areas.json');
        if (! is_file($path)) {
            $this->error('Catalogue file not found.');

            return self::FAILURE;
        }
        try {
            $payload = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if (! is_array($payload)) {
            $this->error('Expected a catalogue object.');

            return self::FAILURE;
        }
        $count = $action->execute($payload);
        $this->info("Imported {$count} areas.");

        return self::SUCCESS;
    }
}
