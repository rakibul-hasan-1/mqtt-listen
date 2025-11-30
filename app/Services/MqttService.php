<?php

namespace App\Services;

use PhpMqtt\Client\Facades\MQTT;
use Illuminate\Support\Facades\Log;

class MqttService
{
    /**
     * Publish a message to an MQTT topic (QoS 0 - fire and forget)
     */
    public function publish(string $topic, $message, int $qos = 0, bool $retain = false): bool
    {
        try {
            // Convert array/object to JSON if needed
            if (is_array($message) || is_object($message)) {
                $message = json_encode($message);
            }

            if ($qos === 0) {
                // QoS 0 - Simple publish without waiting for acknowledgment
                MQTT::publish($topic, $message, $retain);
            } else {
                // QoS 1 or 2 - Requires event loop
                $mqtt = MQTT::connection();
                $mqtt->publish($topic, $message, $qos, $retain);
                $mqtt->loop(true, true);
                $mqtt->disconnect();
            }

            Log::info('MQTT Message Published', [
                'topic' => $topic,
                'message' => $message,
                'qos' => $qos,
                'retain' => $retain
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('MQTT Publish Error', [
                'topic' => $topic,
                'message' => $message,
                'error' => $e->getMessage()
            ]);

            return false;
        }
    }

    /**
     * Publish location data to MQTT
     */
    public function publishLocation(string $deviceId, float $latitude, float $longitude, array $additionalData = []): bool
    {
        $topic = $this->buildLocationTopic($deviceId);

        $data = array_merge([
            'device_id' => $deviceId,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'timestamp' => now()->toIso8601String()
        ], $additionalData);

        return $this->publish($topic, $data);
    }

    /**
     * Build location topic based on device ID
     */
    protected function buildLocationTopic(string $deviceId): string
    {
        $baseTopic = config('mqtt-client.location_topic', 'location');
        return "{$baseTopic}/{$deviceId}";
    }

    /**
     * Subscribe to topics and process messages with a callback
     */
    public function subscribe(array $topics, callable $callback, int $qos = 0): void
    {
        $mqtt = MQTT::connection();

        foreach ($topics as $topic) {
            $mqtt->subscribe($topic, $callback, $qos);
        }

        $mqtt->loop(true);
    }

    /**
     * Test MQTT connection
     */
    public function testConnection(): bool
    {
        try {
            $mqtt = MQTT::connection();
            $testTopic = 'test/connection';
            $testMessage = 'Connection test at ' . now()->toDateTimeString();

            $mqtt->publish($testTopic, $testMessage, 0);
            $mqtt->disconnect();

            Log::info('MQTT Connection Test Successful');

            return true;
        } catch (\Exception $e) {
            Log::error('MQTT Connection Test Failed', [
                'error' => $e->getMessage()
            ]);

            return false;
        }
    }
}
