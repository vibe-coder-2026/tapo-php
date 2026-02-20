<?php

require_once __DIR__ . '/vendor/autoload.php';

use Tapo\P100;
use Tapo\P110;
use Tapo\L530;
use Tapo\MeasureInterval;

// --- P100 / P105 Smart Plug ---
$plug = new P100('192.168.1.100', 'your@email.com', 'your_password');

// Turn on/off
$plug->turnOn();
$plug->turnOff();

// Toggle current state
$plug->toggleState();

// Turn on after 10 seconds
$plug->turnOnWithDelay(10);

// Get device info
$info = $plug->getDeviceInfo();
print_r($info);

// Get device name (decoded from base64)
echo "Device name: " . $plug->getDeviceName() . "\n";

// --- P110 Smart Plug with Energy Monitoring ---
$meter = new P110('192.168.1.101', 'your@email.com', 'your_password');

$meter->turnOn();
print_r($meter->getEnergyUsage());

// Energy data for a time range
$start = mktime(0, 0, 0, 1, 1, 2024);
$end = mktime(0, 0, 0, 12, 31, 2024);
print_r($meter->getEnergyData($start, $end, MeasureInterval::DAYS));

// --- L530 Color Bulb ---
$bulb = new L530('192.168.1.102', 'your@email.com', 'your_password');

$bulb->turnOn();
$bulb->setBrightness(50);
$bulb->setColorTemp(4000);
$bulb->setColor(120, 80); // hue, saturation

// --- Force a specific protocol ---
// Use 'new' for modern firmware, 'old' for legacy devices
$plug = new P100('192.168.1.100', 'your@email.com', 'your_password', 'old');
