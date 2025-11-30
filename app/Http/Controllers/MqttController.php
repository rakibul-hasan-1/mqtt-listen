<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\MqttService;
use Illuminate\Http\JsonResponse;

class MqttController extends Controller
{
    protected MqttService $mqttService;

    public function __construct(MqttService $mqttService)
    {
        $this->mqttService = $mqttService;
    }

    /**
     * Publish a message to MQTT topic
     */
    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'topic' => 'required|string',
            'message' => 'required',
            'qos' => 'integer|min:0|max:2',
            'retain' => 'boolean'
        ]);

        $success = $this->mqttService->publish(
            $validated['topic'],
            $validated['message'],
            $validated['qos'] ?? 0,
            $validated['retain'] ?? false
        );

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Message published successfully' : 'Failed to publish message'
        ], $success ? 200 : 500);
    }

    /**
     * Publish location data
     */
    public function publishLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|string',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'speed' => 'numeric|min:0',
            'heading' => 'numeric|between:0,360',
            'accuracy' => 'numeric|min:0',
            'altitude' => 'numeric'
        ]);

        $additionalData = [];
        foreach (['speed', 'heading', 'accuracy', 'altitude'] as $field) {
            if (isset($validated[$field])) {
                $additionalData[$field] = $validated[$field];
            }
        }

        $success = $this->mqttService->publishLocation(
            $validated['device_id'],
            $validated['latitude'],
            $validated['longitude'],
            $additionalData
        );

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Location published successfully' : 'Failed to publish location'
        ], $success ? 200 : 500);
    }

    /**
     * Test MQTT connection
     */
    public function testConnection(): JsonResponse
    {
        $success = $this->mqttService->testConnection();

        return response()->json([
            'success' => $success,
            'message' => $success ? 'MQTT connection successful' : 'MQTT connection failed',
            'broker' => config('mqtt-client.connections.default.host'),
            'port' => config('mqtt-client.connections.default.port')
        ], $success ? 200 : 500);
    }
}
