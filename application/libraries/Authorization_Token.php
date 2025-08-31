<?php
defined('BASEPATH') OR exit('No direct script access allowed');

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
require_once APPPATH . '/libraries/KeySecret.php';

class Authorization_Token {

    protected $ci;

    public function __construct() {
        $this->ci =& get_instance();
    }

    public function validateToken() {
        $headers = $this->ci->input->request_headers();
        if (!isset($headers['Authorization'])) return false;

        $token = str_replace('Bearer ', '', $headers['Authorization']);

        try {
            $decoded = JWT::decode($token, new Key(KeySecret::getKey(), 'HS256'));
            return $decoded->data;
        } catch (Exception $e) {
            return false;
        }
    }
}
?>
