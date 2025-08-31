<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require APPPATH . '/libraries/REST_Controller.php';
use Restserver\Libraries\REST_Controller;
use \Firebase\JWT\JWT;

class Auth extends REST_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->database();
    }

    public function index_post() {
        $nama     = $this->post('nama');
        $email    = $this->post('email');
        $password = $this->post('password');
        $alamat   = $this->post('alamat');
        $kontak   = $this->post('kontak');
        $role     = $this->post('role'); // 'donatur' atau 'penerima'

        // Validasi input
        if (!$nama || !$email || !$password || !$alamat || !$kontak || !$role) {
            return $this->response([
                'status' => false,
                'message' => 'Semua field wajib diisi: nama, email, password, alamat, kontak, dan role'
            ], 400);
        }

        // Validasi format email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->response([
                'status' => false,
                'message' => 'Format email tidak valid'
            ], 400);
        }

        // Validasi domain email minimal memiliki titik setelah @
        if (!preg_match('/^[^@]+@[^@]+\.[^@]+$/', $email)) {
            return $this->response([
                'status' => false,
                'message' => 'Email harus memiliki domain yang valid (contoh: nama@email.com)'
            ], 400);
        }

        // Validasi role
        if (!in_array($role, ['donatur', 'penerima'])) {
            return $this->response([
                'status' => false,
                'message' => 'Role harus "donatur" atau "penerima"'
            ], 400);
        }

        // Cek email sudah terdaftar?
        $existing = $this->db->get_where('users', ['email' => $email])->row();
        if ($existing) {
            return $this->response([
                'status' => false,
                'message' => 'Email sudah terdaftar'
            ], 409);
        }

        // Simpan ke tabel users
        $data_user = [
            'nama'      => $nama,
            'email'     => $email,
            'password'  => password_hash($password, PASSWORD_DEFAULT),
            'role'      => $role,
            'last_update'   => date('Y-m-d H:i:s')
        ];

        $insert_user = $this->db->insert('users', $data_user);
        if (!$insert_user) {
            return $this->response([
                'status' => false,
                'message' => 'Gagal mendaftarkan user'
            ], 500);
        }

        $id_user = $this->db->insert_id();

        // Tambah ke tabel donatur/penerima
        if ($role === 'donatur') {
            $this->db->insert('donatur', [
                'id_user'       => $id_user,
                'nama'          => $nama,
                'email'         => $email,
                'alamat'        => $alamat,
                'kontak'        => $kontak,
                'last_update'   => date('Y-m-d H:i:s')
            ]);
        } else {
            $this->db->insert('penerima', [
                'id_user'       => $id_user,
                'nama_penerima' => $nama,
                'alamat'        => $alamat,
                'kontak'        => $kontak,
                'last_update'   => date('Y-m-d H:i:s')
            ]);
        }

        return $this->response([
            'status'  => true,
            'message' => 'Registrasi berhasil',
            'data'    => [
                'id_user' => $id_user,
                'role'    => $role
            ]
        ], 201);
    }

}
?>
