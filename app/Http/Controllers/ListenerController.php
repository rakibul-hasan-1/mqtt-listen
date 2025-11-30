<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ListenerController extends Controller
{
    /**
     * Get all locations from Tile38
     */
    public function getLocations()
    {
        $tile38Host = env('TILE38_HOST', 'tile38');
        $tile38Port = env('TILE38_PORT', 9851);

        try {
            $connection = @fsockopen($tile38Host, $tile38Port, $errno, $errstr, 5);

            if ($connection) {
                $command = "SCAN fleet\r\n";
                fwrite($connection, $command);
                $response = fread($connection, 4096);
                fclose($connection);

                return response()->json([
                    'success' => true,
                    'message' => 'Locations retrieved from listener Tile38',
                    'data' => $response,
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Cannot connect to Tile38',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get location for a specific device
     */
    public function getDeviceLocation($deviceId)
    {
        $tile38Host = env('TILE38_HOST', 'tile38');
        $tile38Port = env('TILE38_PORT', 9851);

        try {
            $connection = @fsockopen($tile38Host, $tile38Port, $errno, $errstr, 5);

            if ($connection) {
                $command = "GET fleet {$deviceId}\r\n";
                fwrite($connection, $command);
                $response = fread($connection, 4096);
                fclose($connection);

                return response()->json([
                    'success' => true,
                    'device_id' => $deviceId,
                    'data' => $response,
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Cannot connect to Tile38',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Search nearby devices using geofence
     */
    public function searchNearby(Request $request)
    {
        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius' => 'required|numeric|min:1',
        ]);

        $tile38Host = env('TILE38_HOST', 'tile38');
        $tile38Port = env('TILE38_PORT', 9851);

        try {
            $connection = @fsockopen($tile38Host, $tile38Port, $errno, $errstr, 5);

            if ($connection) {
                // NEARBY command to find devices within radius
                $command = sprintf(
                    "NEARBY fleet POINT %s %s %s\r\n",
                    $validated['latitude'],
                    $validated['longitude'],
                    $validated['radius']
                );

                fwrite($connection, $command);
                $response = fread($connection, 4096);
                fclose($connection);

                return response()->json([
                    'success' => true,
                    'query' => $validated,
                    'data' => $response,
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Cannot connect to Tile38',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
