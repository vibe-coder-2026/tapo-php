<?php

require_once __DIR__ . '/vendor/autoload.php';

use Tapo\P110;

// --- Load credentials ---
$credsFile = __DIR__ . '/credentials.json';
if (!file_exists($credsFile)) {
    fwrite(STDERR, "Missing credentials.json\n");
    exit(1);
}
$creds = json_decode(file_get_contents($credsFile), true);

// --- Parse args ---
if ($argc < 3) {
    fwrite(STDERR, "Usage: php test_live.php <hostname> <command>\n");
    fwrite(STDERR, "Commands: info, on, off, toggle, status, energy, rename <name>\n");
    exit(1);
}

$host = $argv[1];
$command = $argv[2];

$plug = new P110($host, $creds['email'], $creds['password']);

switch ($command) {
    case 'info':
        $info = $plug->getDeviceInfo();
        echo "Name:    " . $plug->getDeviceName() . "\n";
        echo "Model:   " . $info['model'] . "\n";
        echo "Status:  " . ($info['device_on'] ? 'ON' : 'OFF') . "\n";
        echo "IP:      " . $info['ip'] . "\n";
        echo "FW:      " . $info['fw_ver'] . "\n";
        echo "Signal:  " . $info['rssi'] . " dBm\n";
        break;

    case 'on':
        $plug->turnOn();
        echo "Turned ON\n";
        break;

    case 'off':
        $plug->turnOff();
        echo "Turned OFF\n";
        break;

    case 'toggle':
        $plug->toggleState();
        echo "Toggled to " . ($plug->getStatus() ? 'ON' : 'OFF') . "\n";
        break;

    case 'status':
        echo ($plug->getStatus() ? 'ON' : 'OFF') . "\n";
        break;

    case 'energy':
        $energy = $plug->getEnergyUsage();
        echo "Current power: " . $energy['current_power'] . " mW\n";
        echo "Today energy:  " . $energy['today_energy'] . " Wh\n";
        echo "Month energy:  " . $energy['month_energy'] . " Wh\n";
        echo "Today runtime: " . $energy['today_runtime'] . " min\n";
        break;

    case 'rename':
        if ($argc < 4) {
            fwrite(STDERR, "Usage: php test_live.php <hostname> rename <new_name>\n");
            exit(1);
        }
        $newName = $argv[3];
        $plug->request('set_device_info', ['nickname' => base64_encode($newName)]);
        echo "Renamed to: {$newName}\n";
        break;

    default:
        fwrite(STDERR, "Unknown command: {$command}\n");
        fwrite(STDERR, "Commands: info, on, off, toggle, status, energy, rename <name>\n");
        exit(1);
}
