<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use WebSocket\Client;

class WebSocketListener extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'websocket:listen';

    /**
     * The console command description.
     */
    protected $description = 'Listen to WebSocket events and store locations in Tile38';

    private $tile38Connection;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting WebSocket Listener...');

        // Connect to Tile38
        $this->connectToTile38();

        // Connect to broadcaster's WebSocket server
        $wsHost = env('BROADCASTER_WS_HOST', 'host.docker.internal');
        $wsPort = env('BROADCASTER_WS_PORT', 6001);
        $appKey = env('BROADCASTER_APP_KEY', 'broadcaster-key');

        $wsUrl = "wss://{$wsHost}:{$wsPort}/app/{$appKey}?protocol=7";

        $this->info("Connecting to WebSocket: {$wsUrl}");

        try {
            $client = new Client($wsUrl);

            // Subscribe to location-updates channel
            $subscribeMessage = json_encode([
                'event' => 'pusher:subscribe',
                'data' => [
                    'channel' => 'location-updates'
                ]
            ]);

            $client->send($subscribeMessage);
            $this->info('Subscribed to location-updates channel');

            // Listen for messages
            while (true) {
                try {
                    $message = $client->receive();
                    $this->processMessage($message);
                } catch (\Exception $e) {
                    $this->error('Error receiving message: ' . $e->getMessage());
                    sleep(1);
                }
            }
        } catch (\Exception $e) {
            $this->error('WebSocket connection error: ' . $e->getMessage());
            return 1;
        }
    }

    /**
     * Process received WebSocket message
     */
    private function processMessage($message)
    {
        $data = json_decode($message, true);

        if (!$data) {
            return;
        }

        $this->info('Received: ' . $message);

        // Check if this is a location update event
        if (isset($data['event']) && $data['event'] === 'location.updated') {
            $eventData = json_decode($data['data'], true);

            if ($eventData) {
                $this->info("Location Update Received:");
                $this->info("  Device: {$eventData['device_id']}");
                $this->info("  Latitude: {$eventData['latitude']}");
                $this->info("  Longitude: {$eventData['longitude']}");
                $this->info("  Timestamp: {$eventData['timestamp']}");

                // Store in local Tile38
                $this->storeInTile38(
                    $eventData['device_id'],
                    $eventData['latitude'],
                    $eventData['longitude']
                );
            }
        }
    }

    /**
     * Connect to Tile38
     */
    private function connectToTile38()
    {
        $tile38Host = env('TILE38_HOST', 'tile38');
        $tile38Port = env('TILE38_PORT', 9851);

        $this->info("Connecting to Tile38: {$tile38Host}:{$tile38Port}");

        $this->tile38Connection = [
            'host' => $tile38Host,
            'port' => $tile38Port,
        ];
    }

    /**
     * Store location in Tile38
     */
    private function storeInTile38($deviceId, $latitude, $longitude)
    {
        try {
            $connection = @fsockopen(
                $this->tile38Connection['host'],
                $this->tile38Connection['port'],
                $errno,
                $errstr,
                5
            );

            if ($connection) {
                // SET command to store location
                $command = sprintf(
                    "SET fleet %s POINT %s %s\r\n",
                    $deviceId,
                    $latitude,
                    $longitude
                );

                fwrite($connection, $command);
                $response = fread($connection, 1024);
                fclose($connection);

                $this->info("Stored in Tile38: {$deviceId} at ({$latitude}, {$longitude})");
            } else {
                $this->error("Failed to connect to Tile38: {$errstr}");
            }
        } catch (\Exception $e) {
            $this->error('Tile38 error: ' . $e->getMessage());
        }
    }
}
