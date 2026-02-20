#!/usr/bin/env python3
"""
Crypto validation: verify Python operations produce expected values.
Run with: python3 test_crypto.py
Then compare with: php test_crypto.php
"""

from Crypto.Hash import SHA256, SHA1
from Crypto.Cipher import AES

def sha1(data: bytes) -> bytes:
    return SHA1.new(data).digest()

def sha256(data: bytes) -> bytes:
    return SHA256.new(data).digest()

print("=== Tapo Python Crypto Validation ===\n")

username = 'test@example.com'
password = 'testpassword'
local_seed = b'\x01' * 16
remote_seed = b'\x02' * 16

# Test 1: SHA1
sha1_user = sha1(username.encode())
sha1_pass = sha1(password.encode())
print(f"SHA1(username) hex: {sha1_user.hex()}")
print(f"SHA1(password) hex: {sha1_pass.hex()}")

# Test 2: Auth hash
auth_hash = sha256(sha1_user + sha1_pass)
print(f"auth_hash hex:      {auth_hash.hex()}")

# Test 3: local_seed_auth_hash
local_seed_auth_hash = sha256(local_seed + remote_seed + auth_hash)
print(f"local_seed_auth:    {local_seed_auth_hash.hex()}")

# Test 4: handshake2 payload
hs2 = sha256(remote_seed + local_seed + auth_hash)
print(f"handshake2 payload: {hs2.hex()}")

# Test 5: Key derivation
key = sha256(b"lsk" + local_seed + remote_seed + auth_hash)[:16]
print(f"AES key hex:        {key.hex()}")

ivseq = sha256(b"iv" + local_seed + remote_seed + auth_hash)
iv = ivseq[:12]
seq = int.from_bytes(ivseq[-4:], "big", signed=True)
print(f"IV base hex:        {iv.hex()}")
print(f"seq initial:        {seq}")
print(f"seq bytes hex:      {ivseq[-4:].hex()}")

sig = sha256(b"ldk" + local_seed + remote_seed + auth_hash)[:28]
print(f"sig key hex:        {sig.hex()}")

# Test 6: Encryption
test_payload = '{"method":"get_device_info"}'
seq += 1
seq_bytes = seq.to_bytes(4, "big", signed=True)

# PKCS#7 padding
data = test_payload.encode("UTF-8")
pad_l = 16 - (len(data) % 16)
data = data + bytes([pad_l] * pad_l)

# AES-128-CBC
full_iv = iv + seq_bytes
crypto = AES.new(key, AES.MODE_CBC, full_iv)
ciphertext = crypto.encrypt(data)

# Signature
signature = sha256(sig + seq_bytes + ciphertext)
encrypted = signature + ciphertext

print(f"\n--- Encryption test ---")
print(f"payload:            {test_payload}")
print(f"padded len:         {len(data)}")
print(f"full IV hex:        {full_iv.hex()}")
print(f"ciphertext hex:     {ciphertext.hex()}")
print(f"signature hex:      {signature.hex()}")
print(f"encrypted hex:      {encrypted.hex()}")

# Test 7: Decryption
crypto2 = AES.new(key, AES.MODE_CBC, full_iv)
dec = crypto2.decrypt(encrypted[32:])
dec = dec[:-dec[-1]]

print(f"\n--- Decryption test ---")
print(f"decrypted:          {dec.decode('UTF-8')}")
print(f"match:              {'YES' if dec.decode('UTF-8') == test_payload else 'NO'}")

# Test 8: Old protocol credential encoding
import hashlib
from base64 import b64encode

print(f"\n--- Old protocol credential encoding ---")
digest = hashlib.sha1(username.encode("UTF-8")).hexdigest()
username_b64 = b64encode(digest.encode("UTF-8")).decode("UTF-8")
password_b64 = b64encode(password.encode("UTF-8")).decode("UTF-8")
print(f"SHA1(user) hex str: {digest}")
print(f"username b64:       {username_b64}")
print(f"password b64:       {password_b64}")

print(f"\n=== All tests complete ===")
