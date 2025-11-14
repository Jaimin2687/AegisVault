<?php

class Encryption {
    private $key;
    private $cipher = "aes-256-cbc";

    public function __construct($key = null) {
        $this->key = $key ?: $this->generateKey();
    }

    private function generateKey() {
        return openssl_random_pseudo_bytes(32); // 256-bit key
    }

    public function encrypt($data) {
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($this->cipher));
        $encrypted = openssl_encrypt($data, $this->cipher, $this->key, 0, $iv);
        return base64_encode($iv . $encrypted);
    }

    public function decrypt($encryptedData) {
        $data = base64_decode($encryptedData);
        $ivLength = openssl_cipher_iv_length($this->cipher);
        $iv = substr($data, 0, $ivLength);
        $encrypted = substr($data, $ivLength);
        return openssl_decrypt($encrypted, $this->cipher, $this->key, 0, $iv);
    }

    public function getKey() {
        return base64_encode($this->key);
    }

    public function setKey($key) {
        $this->key = base64_decode($key);
    }
}
