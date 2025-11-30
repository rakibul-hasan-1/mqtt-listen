#!/usr/bin/env python3
"""
MQTT WebSocket Listener for Tile38
Connects to MQTT broker over WebSocket and stores locations in Tile38
"""

import paho.mqtt.client as mqtt
import json
import socket
import os
import sys
import time

# Configuration from environment
MQTT_HOST = os.getenv('MQTT_HOST', 'mqtt.bmapsbd.com')
MQTT_PORT = int(os.getenv('MQTT_PORT', '443'))
MQTT_CLIENT_ID = os.getenv('MQTT_CLIENT_ID', 'barikoi-maps_') + str(int(time.time()))
MQTT_TOPIC = os.getenv('MQTT_TOPIC', 'company/68fdc5e7b4e65fe178cfc1ee/+/+/location')
MQTT_USERNAME = os.getenv('MQTT_USERNAME', 'rilus')
MQTT_PASSWORD = os.getenv('MQTT_PASSWORD', 'r1lu5')
MQTT_USE_TLS = os.getenv('MQTT_USE_TLS', 'true').lower() == 'true'
MQTT_WEBSOCKET_PATH = os.getenv('MQTT_WEBSOCKET_PATH', '/mqtt')

TILE38_HOST = os.getenv('TILE38_HOST', 'tile38')
TILE38_PORT = int(os.getenv('TILE38_PORT', '9851'))

def store_in_tile38(device_id, latitude, longitude):
    """Store location in Tile38"""
    try:
        conn = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        conn.settimeout(5)
        conn.connect((TILE38_HOST, TILE38_PORT))
        
        # SET command to store location
        command = f"SET fleet {device_id} POINT {latitude} {longitude}\r\n"
        conn.send(command.encode())
        response = conn.recv(1024).decode()
        conn.close()
        
        print(f"✓ Stored in Tile38: {device_id} at ({latitude}, {longitude})")
        return True
    except Exception as e:
        print(f"✗ Tile38 error: {e}")
        return False

def on_connect(client, userdata, flags, rc, properties=None):
    """Callback when connected to MQTT broker"""
    if rc == 0:
        print(f"✓ Connected to MQTT broker successfully!")
        print(f"Subscribing to topic: {MQTT_TOPIC}")
        client.subscribe(MQTT_TOPIC, qos=0)
        print(f"✓ Subscribed to topic: {MQTT_TOPIC}")
    else:
        print(f"✗ Connection failed with code {rc}")
        error_messages = {
            1: "Connection refused - incorrect protocol version",
            2: "Connection refused - invalid client identifier",
            3: "Connection refused - server unavailable",
            4: "Connection refused - bad username or password",
            5: "Connection refused - not authorized"
        }
        print(f"Error: {error_messages.get(rc, 'Unknown error')}")

def on_message(client, userdata, msg):
    """Callback when message received"""
    try:
        topic = msg.topic
        payload = msg.payload.decode('utf-8')
        
        print(f"\n{'='*60}")
        print(f"Received message on topic: {topic}")
        print(f"Payload: {payload}")
        
        # Try to parse JSON
        try:
            data = json.loads(payload)
            
            # Check for location data
            if isinstance(data, dict):
                device_id = data.get('device_id') or data.get('deviceId') or data.get('user_id') or data.get('id')
                latitude = data.get('latitude') or data.get('lat')
                longitude = data.get('longitude') or data.get('lon') or data.get('lng')
                
                if device_id and latitude and longitude:
                    print(f"Location Update:")
                    print(f"  Device: {device_id}")
                    print(f"  Latitude: {latitude}")
                    print(f"  Longitude: {longitude}")
                    if 'timestamp' in data:
                        print(f"  Timestamp: {data['timestamp']}")
                    
                    # Store in Tile38
                    store_in_tile38(device_id, latitude, longitude)
                else:
                    print("⚠ Message does not contain required location fields (device_id, latitude, longitude)")
            else:
                print("⚠ Payload is not a JSON object")
                
        except json.JSONDecodeError:
            print("⚠ Message is not valid JSON")
            
        print(f"{'='*60}\n")
            
    except Exception as e:
        print(f"✗ Error processing message: {e}")

def on_disconnect(client, userdata, rc, properties=None):
    """Callback when disconnected"""
    if rc != 0:
        print(f"⚠ Unexpected disconnection. Reconnecting... (code: {rc})")

def on_subscribe(client, userdata, mid, granted_qos, properties=None):
    """Callback when subscribed"""
    print(f"✓ Subscription confirmed (QoS: {granted_qos})")

def main():
    """Main function"""
    print("="*60)
    print("Starting MQTT WebSocket Listener...")
    print("="*60)
    print(f"MQTT Broker: {MQTT_HOST}:{MQTT_PORT}")
    print(f"Client ID: {MQTT_CLIENT_ID}")
    print(f"Username: {MQTT_USERNAME}")
    print(f"Using TLS: {MQTT_USE_TLS}")
    print(f"WebSocket Path: {MQTT_WEBSOCKET_PATH}")
    print(f"Topic: {MQTT_TOPIC}")
    print(f"Tile38: {TILE38_HOST}:{TILE38_PORT}")
    print("="*60)
    
    # Create MQTT client
    client = mqtt.Client(
        client_id=MQTT_CLIENT_ID,
        protocol=mqtt.MQTTv311,
        transport="websockets"  # Use WebSocket transport
    )
    
    # Set credentials
    if MQTT_USERNAME and MQTT_PASSWORD:
        client.username_pw_set(MQTT_USERNAME, MQTT_PASSWORD)
    
    # Set TLS
    if MQTT_USE_TLS:
        client.tls_set()
    
    # Set callbacks
    client.on_connect = on_connect
    client.on_message = on_message
    client.on_disconnect = on_disconnect
    client.on_subscribe = on_subscribe
    
    # Set WebSocket path
    client.ws_set_options(path=MQTT_WEBSOCKET_PATH)
    
    # Connect to broker
    print("Attempting to connect...")
    try:
        client.connect(MQTT_HOST, MQTT_PORT, keepalive=60)
        
        # Start loop
        print("Starting message loop...")
        client.loop_forever()
        
    except KeyboardInterrupt:
        print("\n\n⚠ Interrupted by user")
        client.disconnect()
        sys.exit(0)
    except Exception as e:
        print(f"\n✗ Connection error: {e}")
        print("\nTroubleshooting tips:")
        print("1. Verify the MQTT broker supports WebSocket connections")
        print("2. Check if the WebSocket path is correct (try /mqtt, /ws, or /)")
        print("3. Verify username and password are correct")
        print("4. Check firewall/network settings")
        sys.exit(1)

if __name__ == "__main__":
    main()

