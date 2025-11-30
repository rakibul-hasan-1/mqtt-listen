<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use WebSocket\Client;
use WebSocket\ConnectionException;

class MqttListenerCommand extends Command
{
    protected $signature = 'mqtt:listen {--topic=* : Topics to subscribe to}';
    protected $description = 'Listen to MQTT topics over WebSocket and process messages';

    private $client;
    private $connected = false;
    private $keepAlive = 60;

    public function handle()
    {
        $this->info('Starting MQTT WebSocket Listener...');

        try {
            // Configuration
            $host = env('MQTT_HOST', 'mqtt.bmapsbd.com');
            $port = (int) env('MQTT_PORT', 443);
            $path = env('MQTT_WEBSOCKET_PATH', '/mqtt');
            $clientId = (env('MQTT_CLIENT_ID') ?: 'laravel_mqtt_ws_') . uniqid();
            $username = env('MQTT_AUTH_USERNAME');
            $password = env('MQTT_AUTH_PASSWORD');

            // Get topics
            $topics = $this->option('topic');
            if (empty($topics)) {
                $topics = [env('MQTT_TOPIC', 'company/68fdc5e7b4e65fe178cfc1ee/+/+/location')];
            }

            $this->info("Connecting to wss://{$host}:{$port}{$path}");
            $this->info("Client ID: {$clientId}");

            // Connect
            if ($this->connect($host, $port, $path, $clientId, $username, $password)) {
                // Subscribe to topics
                foreach ($topics as $topic) {
                    $this->info("Subscribing to: {$topic}");
                    $this->subscribe($topic);
                }

                $this->info('Listener started. Waiting for messages... (Press Ctrl+C to stop)');
                $this->info('');

                // Start listening loop
                $this->loop();
            }

        } catch (\Exception $e) {
            $this->error('MQTT Listener Error: ' . $e->getMessage());
            Log::error('MQTT WebSocket Listener Error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 1;
        }

        return 0;
    }

    private function connect($host, $port, $path, $clientId, $username, $password)
    {
        try {
            $wsUrl = "wss://{$host}:{$port}{$path}";

            $this->client = new Client($wsUrl, [
                'timeout' => 60,
                'headers' => ['Sec-WebSocket-Protocol' => 'mqtt'],
                'context' => stream_context_create([
                    'ssl' => [
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                        'allow_self_signed' => true
                    ]
                ])
            ]);

            // Send MQTT CONNECT packet
            $this->sendConnect($clientId, $username, $password);

            // Wait for CONNACK
            $response = $this->client->receive();

            if ($this->parseConnack($response)) {
                $this->connected = true;
                $this->info('✓ MQTT connection successful!');
                return true;
            }

            return false;

        } catch (\Exception $e) {
            $this->error('Connection error: ' . $e->getMessage());
            return false;
        }
    }

    private function sendConnect($clientId, $username, $password)
    {
        // MQTT CONNECT packet for MQTT 3.1.1
        $packet = chr(0x10); // CONNECT packet type

        // Protocol name and version
        $protocolName = chr(0x00) . chr(0x04) . 'MQTT';
        $protocolLevel = chr(0x04); // MQTT 3.1.1

        // Connect flags
        $connectFlags = 0x02; // Clean session
        if ($username) {
            $connectFlags |= 0x80; // Username flag
            if ($password) {
                $connectFlags |= 0x40; // Password flag
            }
        }

        $keepAlive = pack('n', $this->keepAlive);

        // Payload
        $payload = $this->encodeString($clientId);
        if ($username) {
            $payload .= $this->encodeString($username);
            if ($password) {
                $payload .= $this->encodeString($password);
            }
        }

        $variableHeader = $protocolName . $protocolLevel . chr($connectFlags) . $keepAlive;
        $remainingLength = strlen($variableHeader) + strlen($payload);

        $packet .= $this->encodeRemainingLength($remainingLength);
        $packet .= $variableHeader . $payload;

        $this->client->send($packet, 'binary');
    }

    private function parseConnack($data)
    {
        if (strlen($data) < 4) {
            return false;
        }

        $returnCode = ord($data[3]);
        return $returnCode === 0;
    }

    private function subscribe($topic)
    {
        $packet = chr(0x82); // SUBSCRIBE with QoS 1
        $messageId = rand(1, 65535);
        $payload = pack('n', $messageId);
        $payload .= $this->encodeString($topic);
        $payload .= chr(0); // QoS 0

        $packet .= $this->encodeRemainingLength(strlen($payload));
        $packet .= $payload;

        $this->client->send($packet, 'binary');

        // Wait for SUBACK
        $this->client->receive();
    }

    private function loop()
    {
        $lastPing = time();

        while ($this->connected) {
            try {
                // Send PINGREQ
                if (time() - $lastPing >= $this->keepAlive - 5) {
                    $this->client->send(chr(0xC0) . chr(0x00), 'binary');
                    $lastPing = time();
                }

                // Receive messages
                $this->client->setTimeout(5);
                $data = $this->client->receive();

                if ($data) {
                    $this->handleMqttMessage($data);
                }

            } catch (ConnectionException $e) {
                // Timeout is normal
                continue;
            } catch (\Exception $e) {
                $this->error('Error: ' . $e->getMessage());
                break;
            }
        }
    }

    private function handleMqttMessage($data)
    {
        if (strlen($data) < 2) {
            return;
        }

        $messageType = (ord($data[0]) >> 4) & 0x0F;

        if ($messageType === 3) { // PUBLISH
            $pos = 1;
            $remainingLength = $this->decodeRemainingLength($data, $pos);

            // Parse topic
            $topicLength = unpack('n', substr($data, $pos, 2))[1];
            $pos += 2;
            $topic = substr($data, $pos, $topicLength);
            $pos += $topicLength;

            // Get payload
            $message = substr($data, $pos);

            // Handle message
            $this->handleMessage($topic, $message);
        }
    }

    private function encodeString($str)
    {
        return pack('n', strlen($str)) . $str;
    }

    private function encodeRemainingLength($length)
    {
        $encoded = '';
        do {
            $digit = $length % 128;
            $length = floor($length / 128);
            if ($length > 0) {
                $digit |= 0x80;
            }
            $encoded .= chr($digit);
        } while ($length > 0);
        return $encoded;
    }

    private function decodeRemainingLength($data, &$pos)
    {
        $multiplier = 1;
        $value = 0;
        do {
            $digit = ord($data[$pos++]);
            $value += ($digit & 127) * $multiplier;
            $multiplier *= 128;
        } while (($digit & 128) != 0);
        return $value;
    }

    /**
     * Handle incoming MQTT messages
     */
    protected function handleMessage(string $topic, string $message): void
    {
        $this->line("─────────────────────────────────────────────");
        $this->info("Topic: {$topic}");
        $this->line("Message: " . substr($message, 0, 200) . (strlen($message) > 200 ? '...' : ''));
        $this->line("Time: " . now()->toDateTimeString());

        // Log the message
        Log::info('MQTT Message Received', [
            'topic' => $topic,
            'message' => $message,
            'timestamp' => now()->toDateTimeString()
        ]);

        // Try to decode JSON messages
        $data = json_decode($message, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            // Process location data
            $deviceId = $data['device_id'] ?? $data['deviceId'] ?? $data['user_id'] ?? $data['id'] ?? null;
            $latitude = $data['latitude'] ?? $data['lat'] ?? null;
            $longitude = $data['longitude'] ?? $data['lon'] ?? $data['lng'] ?? null;

            if ($deviceId && $latitude && $longitude) {
                $this->comment("  Location: Device {$deviceId} at ({$latitude}, {$longitude})");

                // Store in Tile38
                $this->processMessageData($topic, $data);
            }
        }

        $this->line("─────────────────────────────────────────────");
    }

    /**
     * Process message data based on business logic
     */
    protected function processMessageData(string $topic, array $data): void
    {
        // Extract device ID and location
        $deviceId = $data['device_id'] ?? $data['deviceId'] ?? $data['user_id'] ?? $data['id'] ?? null;
        $latitude = $data['latitude'] ?? $data['lat'] ?? null;
        $longitude = $data['longitude'] ?? $data['lon'] ?? $data['lng'] ?? null;

        if ($deviceId && $latitude && $longitude) {
            try {
                $tile38Host = env('TILE38_HOST', 'tile38');
                $tile38Port = (int) env('TILE38_PORT', 9851);

                $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
                if ($socket) {
                    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 5, 'usec' => 0]);

                    if (@socket_connect($socket, $tile38Host, $tile38Port)) {
                        $command = "SET fleet $deviceId POINT $latitude $longitude\r\n";
                        socket_write($socket, $command, strlen($command));
                        socket_read($socket, 1024);
                        socket_close($socket);

                        $this->info("  ✓ Stored in Tile38");
                    } else {
                        $this->error("  ✗ Failed to connect to Tile38");
                    }
                } else {
                    $this->error("  ✗ Failed to create socket");
                }
            } catch (\Exception $e) {
                $this->error("  ✗ Tile38 error: " . $e->getMessage());
                Log::error('Tile38 Storage Error', [
                    'device_id' => $deviceId,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'error' => $e->getMessage()
                ]);
            }
        }
    }
}
