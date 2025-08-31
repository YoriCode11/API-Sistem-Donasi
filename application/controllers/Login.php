<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once FCPATH . 'vendor/autoload.php';
require APPPATH . '/libraries/REST_Controller.php';
require APPPATH . '/libraries/KeySecret.php';

use Restserver\Libraries\REST_Controller;
use Firebase\JWT\JWT;

class Login extends REST_Controller {

    public function __construct($config = 'rest') {
        parent::__construct($config);
        $this->load->database();
    }

    public function index_post() {
        $email    = $this->post('email');
        $password = $this->post('password');

        if (!$email || !$password) {
            return $this->response([
                'status' => false,
                'message' => 'Email dan password wajib diisi'
            ], 400);
        }

        $user = $this->db->get_where('users', ['email' => $email], 1)->row();

        if (!$user) {
            return $this->response([
                'status' => false,
                'message' => 'Email tidak ditemukan'
            ], 404);
        }

        if (!password_verify($password, $user->password)) {
            return $this->response([
                'status' => false,
                'message' => 'Password salah'
            ], 401);
        }

        $secret_key = KeySecret::getKey();

        $payload = [
            "iss" => "donasi-app",
            "aud" => "donasi-user",
            "iat" => time(),
            "exp" => time() + 3600, // Token valid selama 1 jam
            "data" => [
                "id_user" => $user->id_user,
                "nama"    => $user->nama,
                "email"   => $user->email,
                "role"    => $user->role
            ]
        ];

        $jwt = JWT::encode($payload, $secret_key, 'HS256');

        return $this->response([
            'status' => true,
            'message' => 'Login sukses',
            'token'   => $jwt
        ], 200);
    }
}
?>