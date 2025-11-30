<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Facades\MQTT;

class MqttListener extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'mqtt:listen';

    /**
     * The console command description.
     */
    protected $description = 'Listen to MQTT messages and store locations in Tile38';

    private $tile38Connection;

    /**
     * Execute the console command.
     */
    public function handle()
    {

        $mqtt = MQTT::connection();
        $mqtt->subscribe('company/68fdc5e7b4e65fe178cfc1ee/+/+/location', function (string $topic, string $message) {
            echo sprintf('Received QoS level 1 message on topic [%s]: %s', $topic, $message);
        }, 1);
        $mqtt->loop(true);
        return 0;
        $this->info('Starting MQTT Listener...');

        // Connect to Tile38
        $this->connectToTile38();

        // MQTT Configuration
        $mqttHost = env('MQTT_HOST', 'localhost');
        $mqttPort = env('MQTT_PORT', 1883);
        $mqttClientId = env('MQTT_CLIENT_ID', 'tile38_listener_' . uniqid());
        $mqttTopic = env('MQTT_TOPIC', 'location/updates');
        $mqttUsername = env('MQTT_USERNAME', null);
        $mqttPassword = env('MQTT_PASSWORD', null);
        $mqttUseTls = env('MQTT_USE_TLS', false);
        $mqttTlsVerifyPeer = env('MQTT_TLS_VERIFY_PEER', true);
        $mqttTlsVerifyPeerName = env('MQTT_TLS_VERIFY_PEER_NAME', true);
        $mqttProtocolVersion = env('MQTT_PROTOCOL_VERSION', MqttClient::MQTT_3_1_1);
        $mqttConnectionTimeout = env('MQTT_CONNECTION_TIMEOUT', 60);
        $mqttCleanSession = env('MQTT_CLEAN_SESSION', true);

        $this->info("Connecting to MQTT Broker: {$mqttHost}:{$mqttPort}");
        $this->info("Client ID: {$mqttClientId}");
        $this->info("Username: " . ($mqttUsername ?: 'none'));
        $this->info("Using TLS: " . ($mqttUseTls ? 'Yes' : 'No'));
        $this->info("Topic: {$mqttTopic}");

        try {
            // Create MQTT client with TLS support
            $mqtt = new MqttClient($mqttHost, $mqttPort, $mqttClientId, $mqttProtocolVersion);

            // Configure connection settings
            $connectionSettings = (new ConnectionSettings)
                ->setConnectTimeout($mqttConnectionTimeout)
                ->setSocketTimeout($mqttConnectionTimeout)
                ->setResendTimeout($mqttConnectionTimeout)
                ->setKeepAliveInterval(60)
                ->setLastWillTopic('client/disconnect')
                ->setLastWillMessage('MQTT listener disconnected')
                ->setLastWillQualityOfService(0);

            // Set credentials if provided
            if ($mqttUsername && $mqttPassword) {
                $this->info('Setting authentication credentials...');
                $connectionSettings
                    ->setUsername($mqttUsername)
                    ->setPassword($mqttPassword);
            }

            // Configure TLS/SSL if enabled
            if ($mqttUseTls || $mqttPort == 8883 || $mqttPort == 443) {
                $this->info('Configuring TLS/SSL connection...');
                $connectionSettings
                    ->setUseTls(true)
                    ->setTlsSelfSignedAllowed(!$mqttTlsVerifyPeer)
                    ->setTlsVerifyPeer($mqttTlsVerifyPeer)
                    ->setTlsVerifyPeerName($mqttTlsVerifyPeerName);
            }

            $this->info('Attempting to connect...');
            
            // Connect to MQTT broker
            $mqtt->connect($connectionSettings, $mqttCleanSession);
            $this->info('✓ Connected to MQTT broker successfully!');

            // Subscribe to the topic
            $mqtt->subscribe($mqttTopic, function ($topic, $message) {
                $this->processMessage($topic, $message);
            }, 0);

            $this->info("Subscribed to topic: {$mqttTopic}");

            // Keep listening for messages
            $mqtt->loop(true);

        } catch (\Exception $e) {
            $this->error('MQTT connection error: ' . $e->getMessage());
            $this->error('Stack trace: ' . $e->getTraceAsString());
            $this->newLine();
            $this->warn('Troubleshooting tips:');
            $this->warn('1. Check if the broker supports MQTT protocol (not just WebSocket MQTT)');
            $this->warn('2. Verify username and password are correct');
            $this->warn('3. Try different MQTT protocol versions (3.1, 3.1.1, or 5.0)');
            $this->warn('4. Check if the broker requires WebSocket connection on port 443');
            $this->warn('5. Verify firewall/network settings allow MQTT connections');
            return 1;
        }
    }

    /**
     * Process received MQTT message
     */
    private function processMessage($topic, $message)
    {
        $this->info("Received message on topic: {$topic}");
        $this->info("Message: {$message}");

        $data = json_decode($message, true);

        if (!$data) {
            $this->error('Invalid JSON message received');
            return;
        }

        // Check if the message contains location data
        if (isset($data['device_id']) && isset($data['latitude']) && isset($data['longitude'])) {
            $this->info("Location Update Received:");
            $this->info("  Device: {$data['device_id']}");
            $this->info("  Latitude: {$data['latitude']}");
            $this->info("  Longitude: {$data['longitude']}");
            
            if (isset($data['timestamp'])) {
                $this->info("  Timestamp: {$data['timestamp']}");
            }

            // Store in Tile38
            $this->storeInTile38(
                $data['device_id'],
                $data['latitude'],
                $data['longitude']
            );
        } else {
            $this->warn('Message does not contain required location fields (device_id, latitude, longitude)');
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

