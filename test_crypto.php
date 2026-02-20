<?php

/**
 * Crypto validation: verify PHP operations match Python exactly.
 * Run with: php test_crypto.php
 * Then compare with: python3 test_crypto.py
 */

echo "=== Tapo PHP Crypto Validation ===\n\n";

// Use fixed test values so we can compare with Python
$username = 'test@example.com';
$password = 'testpassword';
$localSeed = str_repeat("\x01", 16);  // fixed for testing
$remoteSeed = str_repeat("\x02", 16); // fixed for testing

// --- Test 1: SHA1 ---
$sha1_user = hash('sha1', $username, true);
$sha1_pass = hash('sha1', $password, true);
echo "SHA1(username) hex: " . bin2hex($sha1_user) . "\n";
echo "SHA1(password) hex: " . bin2hex($sha1_pass) . "\n";

// --- Test 2: Auth hash = SHA256( SHA1(user) + SHA1(pass) ) ---
$authHash = hash('sha256', $sha1_user . $sha1_pass, true);
echo "auth_hash hex:      " . bin2hex($authHash) . "\n";

// --- Test 3: local_seed_auth_hash = SHA256(local_seed + remote_seed + auth_hash) ---
$localSeedAuthHash = hash('sha256', $localSeed . $remoteSeed . $authHash, true);
echo "local_seed_auth:    " . bin2hex($localSeedAuthHash) . "\n";

// --- Test 4: handshake2 payload = SHA256(remote_seed + local_seed + auth_hash) ---
$hs2 = hash('sha256', $remoteSeed . $localSeed . $authHash, true);
echo "handshake2 payload: " . bin2hex($hs2) . "\n";

// --- Test 5: Key derivation ---
$key = substr(hash('sha256', "lsk" . $localSeed . $remoteSeed . $authHash, true), 0, 16);
echo "AES key hex:        " . bin2hex($key) . "\n";

$ivSeq = hash('sha256', "iv" . $localSeed . $remoteSeed . $authHash, true);
$iv = substr($ivSeq, 0, 12);
$seqBytes = substr($ivSeq, -4);
$seqUnsigned = unpack('N', $seqBytes)[1];
$seq = ($seqUnsigned >= 0x80000000) ? $seqUnsigned - 0x100000000 : $seqUnsigned;
echo "IV base hex:        " . bin2hex($iv) . "\n";
echo "seq initial:        {$seq}\n";
echo "seq bytes hex:      " . bin2hex($seqBytes) . "\n";

$sig = substr(hash('sha256', "ldk" . $localSeed . $remoteSeed . $authHash, true), 0, 28);
echo "sig key hex:        " . bin2hex($sig) . "\n";

// --- Test 6: Encryption ---
$testPayload = '{"method":"get_device_info"}';
$seq++; // increment before encryption (matches Python)
$seqPacked = pack('N', $seq & 0xFFFFFFFF);

// PKCS#7 padding
$padLen = 16 - (strlen($testPayload) % 16);
$paddedData = $testPayload . str_repeat(chr($padLen), $padLen);

// AES-128-CBC: IV = iv_base(12) + seq(4) = 16 bytes
$fullIv = $iv . $seqPacked;
$ciphertext = openssl_encrypt($paddedData, 'aes-128-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $fullIv);

// Signature
$signature = hash('sha256', $sig . $seqPacked . $ciphertext, true);
$encrypted = $signature . $ciphertext;

echo "\n--- Encryption test ---\n";
echo "payload:            " . $testPayload . "\n";
echo "padded len:         " . strlen($paddedData) . "\n";
echo "full IV hex:        " . bin2hex($fullIv) . "\n";
echo "ciphertext hex:     " . bin2hex($ciphertext) . "\n";
echo "signature hex:      " . bin2hex($signature) . "\n";
echo "encrypted hex:      " . bin2hex($encrypted) . "\n";

// --- Test 7: Decryption (decrypt what we just encrypted) ---
$decCiphertext = substr($encrypted, 32);
$decrypted = openssl_decrypt($decCiphertext, 'aes-128-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $fullIv);
$decPadLen = ord($decrypted[strlen($decrypted) - 1]);
$decrypted = substr($decrypted, 0, -$decPadLen);

echo "\n--- Decryption test ---\n";
echo "decrypted:          " . $decrypted . "\n";
echo "match:              " . ($decrypted === $testPayload ? 'YES' : 'NO') . "\n";

// --- Test 8: Old protocol credential encoding ---
echo "\n--- Old protocol credential encoding ---\n";
$usernameHashHex = hash('sha1', $username); // hex string
$usernameB64 = base64_encode($usernameHashHex);
$passwordB64 = base64_encode($password);
echo "SHA1(user) hex str: " . $usernameHashHex . "\n";
echo "username b64:       " . $usernameB64 . "\n";
echo "password b64:       " . $passwordB64 . "\n";

echo "\n=== All tests complete ===\n";
