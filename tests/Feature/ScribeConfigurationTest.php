<?php

namespace Tests\Feature;

use Knuckles\Scribe\Config\Defaults;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ScribeConfigurationTest extends TestCase
{
    public function test_configuration_loads_without_documentation_dependencies(): void
    {
        $script = <<<'PHP'
        $loader = require $argv[1].'/vendor/autoload.php';
        $loader->unregister();
        spl_autoload_register(static function (string $class) use ($loader): void {
            if (!str_starts_with($class, 'Knuckles\\Scribe\\')) {
                $loader->loadClass($class);
            }
        });
        $app = new Illuminate\Foundation\Application($argv[1]);
        $app->instance('config', new Illuminate\Config\Repository);
        $config = require $argv[1].'/config/scribe.php';
        echo json_encode($config, JSON_THROW_ON_ERROR);
        PHP;

        $process = new Process([
            PHP_BINARY,
            '-r',
            $script,
            base_path(),
        ]);

        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertSame('[]', $process->getOutput());
    }

    public function test_documentation_configuration_is_preserved_when_scribe_is_installed(): void
    {
        $this->assertSame('bearer', config('scribe.auth.in'));
        $this->assertSame('static', config('scribe.type'));
        $this->assertSame(Defaults::METADATA_STRATEGIES, config('scribe.strategies.metadata'));
    }
}
