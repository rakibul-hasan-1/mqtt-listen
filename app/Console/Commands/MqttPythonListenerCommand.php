<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class MqttPythonListenerCommand extends Command
{
    protected $signature = 'mqtt:listen-python';
    protected $description = 'Listen to MQTT topics using Python WebSocket listener';

    public function handle()
    {
        $this->info('Starting MQTT Python WebSocket Listener...');
        $this->info('');

        $scriptPath = base_path('scripts/mqtt_websocket_listener.py');

        // Check if Python script exists
        if (!file_exists($scriptPath)) {
            $this->error("Python script not found at: {$scriptPath}");
            return 1;
        }

        // Check if Python is installed
        $pythonCheck = Process::fromShellCommandline('python3 --version');
        $pythonCheck->run();

        if (!$pythonCheck->isSuccessful()) {
            $this->error('Python 3 is not installed or not in PATH');
            return 1;
        }

        $this->comment('Python version: ' . trim($pythonCheck->getOutput()));
        $this->info('Script: ' . $scriptPath);
        $this->info('');

        // Create the process with environment variables
        $process = new Process(['python3', $scriptPath]);
        $process->setTimeout(null); // No timeout
        $process->setIdleTimeout(null);

        // Get current environment and merge MQTT settings
        $envVars = array_merge($_ENV, [
            'MQTT_HOST' => env('MQTT_HOST', 'mqtt.bmapsbd.com'),
            'MQTT_PORT' => (string) env('MQTT_PORT', '443'),
            'MQTT_CLIENT_ID' => env('MQTT_CLIENT_ID', 'laravel_listener_01'),
            'MQTT_TOPIC' => env('MQTT_TOPIC', 'company/68fdc5e7b4e65fe178cfc1ee/+/+/location'),
            'MQTT_USERNAME' => env('MQTT_AUTH_USERNAME', 'rilus'),
            'MQTT_PASSWORD' => env('MQTT_AUTH_PASSWORD', 'r1lu5'),
            'MQTT_USE_TLS' => 'true',  // Force TLS to true
            'MQTT_WEBSOCKET_PATH' => env('MQTT_WEBSOCKET_PATH', '/mqtt'),
            'TILE38_HOST' => env('TILE38_HOST', 'tile38'),
            'TILE38_PORT' => (string) env('TILE38_PORT', '9851'),
        ]);

        $process->setEnv($envVars);

        try {
            // Start the process
            $process->start();

            $this->info('Process started. Listening for messages...');
            $this->info('Press Ctrl+C to stop');
            $this->info('');

            // Stream the output in real-time
            foreach ($process as $type => $data) {
                if ($process::OUT === $type) {
                    // Standard output - print each line
                    $lines = explode("\n", $data);
                    foreach ($lines as $line) {
                        if (!empty(trim($line))) {
                            // Color-code output based on content
                            if (str_contains($line, '✓') || str_contains($line, 'successful') || str_contains($line, 'Connected')) {
                                $this->info($line);
                            } elseif (str_contains($line, '✗') || str_contains($line, 'Error') || str_contains($line, 'error')) {
                                $this->error($line);
                            } elseif (str_contains($line, '⚠') || str_contains($line, 'Warning')) {
                                $this->warn($line);
                            } elseif (str_contains($line, '===') || str_contains($line, '---')) {
                                $this->comment($line);
                            } elseif (str_contains($line, 'Received message') || str_contains($line, 'Location Update')) {
                                $this->line('<fg=cyan>' . $line . '</>');
                            } else {
                                $this->line($line);
                            }
                        }
                    }
                } else {
                    // Error output
                    $this->error($data);
                }
            }

            // Wait for the process to finish (it won't unless interrupted)
            $process->wait();

        } catch (\Exception $e) {
            $this->error('Process error: ' . $e->getMessage());

            // Try to stop the process gracefully
            if ($process->isRunning()) {
                $process->stop(3, SIGINT);
            }

            return 1;
        }

        return 0;
    }
}
