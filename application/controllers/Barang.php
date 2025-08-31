<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once FCPATH . 'vendor/autoload.php';
require APPPATH . '/libraries/REST_Controller.php';
require APPPATH . '/libraries/Authorization_Token.php';

use Restserver\Libraries\REST_Controller;

class Barang extends REST_Controller {

    protected $auth;
    protected $user_data;

    function __construct($config = 'rest') {
        parent::__construct($config);
        $this->load->driver('cache', ['adapter' => 'apc', 'backup' => 'file']);
        $this->auth = new Authorization_Token(); // Perbaikan disini
    }

    private function authorize() {
        $this->user_data = $this->auth->validateToken();
        if (!$this->user_data) {
            $this->response(['message' => 'Unauthorized'], 401);
            exit;
        }
        if ($this->user_data->role !== 'donatur') {
            $this->response(['message' => 'Forbidden: Bukan role donatur'], 403);
            exit;
        }
    }

    public function index_post() {
        $this->authorize();

        $id_user = $this->user_data->id_user;
        $donatur = $this->db->get_where('donatur', ['id_user' => $id_user])->row();

        if (!$donatur) {
            return $this->response([
                'code' => 404,
                'message' => 'Donatur tidak ditemukan untuk user ini'
            ], 404);
        }

        $id_donatur     = $donatur->id_donatur;
        $nama_barang    = $this->post('nama_barang');
        $kondisi        = $this->post('kondisi');
        $tanggal_donasi = $this->post('tanggal_donasi');
        $id_kategori    = $this->post('id_kategori');

        if (!$nama_barang || !$id_kategori) {
            return $this->response([
                'code' => 400,
                'message' => 'nama_barang dan id_kategori wajib diisi'
            ], 400);
        }

        // Cek idempotensi
        $this->db->where([
            'id_donatur'   => $id_donatur,
            'nama_barang' => $nama_barang,
            'id_kategori' => $id_kategori
        ]);
        $existing = $this->db->get('barang_donasi')->row();
        if ($existing) {
            return $this->response([
                'code' => 409,
                'message' => 'Barang ini sudah terdaftar oleh Anda'
            ], 409);
        }

        $data = [
            'nama_barang'    => $nama_barang,
            'kondisi'        => $kondisi,
            'tanggal_donasi' => $tanggal_donasi,
            'id_donatur'     => $id_donatur,
            'id_kategori'    => $id_kategori,
            'last_update'    => date('Y-m-d H:i:s')
        ];

        if ($this->db->insert('barang_donasi', $data)) {
            return $this->response([
                'code' => 201,
                'message' => 'Barang berhasil ditambahkan'
            ], 201);
        } else {
            return $this->response([
                'code' => 502,
                'message' => 'Gagal menambahkan barang'
            ], 502);
        }
    }

    public function index_put() {
        $this->authorize();

        $id_user = $this->user_data->id_user;
        $donatur = $this->db->get_where('donatur', ['id_user' => $id_user])->row();

        if (!$donatur) {
            return $this->response([
                'code' => 404,
                'message' => 'Donatur tidak ditemukan untuk user ini'
            ], 404);
        }

        $id_donatur = $donatur->id_donatur;
        $id_barang  = $this->put('id_barang');

        // Ambil barang berdasarkan id
        $barang = $this->db->get_where('barang_donasi', ['id_barang' => $id_barang])->row();

        if (!$barang) {
            return $this->response(['code' => 404, 'message' => 'Barang tidak ditemukan'], 404);
        }

        // Pastikan donatur yang login adalah pemilik barang
        if ($barang->id_donatur != $id_donatur) {
            return $this->response(['code' => 403, 'message' => 'Bukan pemilik barang'], 403);
        }

        $update_data = [
            'nama_barang'    => $this->put('nama_barang') ?? $barang->nama_barang,
            'kondisi'        => $this->put('kondisi') ?? $barang->kondisi,
            'tanggal_donasi' => $this->put('tanggal_donasi') ?? $barang->tanggal_donasi,
            'id_kategori'    => $this->put('id_kategori') ?? $barang->id_kategori,
            'last_update'    => date('Y-m-d H:i:s')
        ];

        $this->db->where('id_barang', $id_barang);
            $update = $this->db->update('barang_donasi', $update_data);

            return $update ?
                $this->response(['code' => 200, 'message' => 'Barang berhasil diperbarui'], 200) :
                $this->response(['code' => 500, 'message' => 'Gagal memperbarui barang'], 500);
    }

    public function index_get() {
        $this->authorize();

        $id_user = $this->user_data->id_user;
        $donatur = $this->db->get_where('donatur', ['id_user' => $id_user])->row();

        if (!$donatur) {
            return $this->response([
                'code' => 404,
                'message' => 'Donatur tidak ditemukan untuk user ini'
            ], 404);
        }

        $id_donatur = $donatur->id_donatur;

        $this->db->where('id_donatur', $id_donatur);
        $barang_list = $this->db->get('barang_donasi')->result();

        $output = [];
        $last_update = null;

        foreach ($barang_list as $b) {
            $output[] = [
                'id_barang'      => $b->id_barang,
                'nama_barang'    => $b->nama_barang,
                'kondisi'        => $b->kondisi,
                'tanggal_donasi' => $b->tanggal_donasi,
                'id_kategori'    => $b->id_kategori,
                '_links' => [
                    (object)[
                        'href' => 'barang?id_barang=' . $b->id_barang,
                        'rel'  => 'self',
                        'type' => 'GET'
                    ],
                    (object)[
                        'href' => 'kategori_barang?id_kategori=' . $b->id_kategori,
                        'rel'  => 'kategori',
                        'type' => 'GET'
                    ]
                ]
            ];

            if (isset($b->last_update)) {
                $last_update = $b->last_update;
            }
        }

        if ($last_update !== null) {
            $etag = hash('sha256', $last_update);
            $this->cache->save($etag, $output, 300);
            $this->output->set_header('ETag: ' . $etag);
            $this->output->set_header('Cache-Control: must-revalidate');

            if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
                $this->output->set_status_header(304);
                return;
            }
        }

        $this->response([
            'took'    => $_SERVER["REQUEST_TIME_FLOAT"],
            'code'    => 200,
            'message' => 'Barang donasi berhasil diambil',
            'data'    => $output
        ], 200);
    }

    public function index_delete() {
        $this->authorize();

        $id_user = $this->user_data->id_user;

        // Ambil data donatur dari user
        $donatur = $this->db->get_where('donatur', ['id_user' => $id_user])->row();

        if (!$donatur || !isset($donatur->id_donatur)) {
            return $this->response([
                'code' => 404,
                'message' => 'Donatur tidak ditemukan untuk user ini'
            ], 404);
        }

        $id_donatur = $donatur->id_donatur;

        $nama_barang = $this->delete('nama_barang');
        if (!$nama_barang) {
            return $this->response([
                'code' => 400,
                'message' => 'Nama barang harus disertakan'
            ], 400);
        }

        // Cari barang berdasarkan nama dan donatur
        $barang = $this->db->get_where('barang_donasi', [
            'nama_barang' => $nama_barang,
            'id_donatur' => $id_donatur
        ])->row();

        if (!$barang) {
            return $this->response([
                'code' => 404,
                'message' => 'Barang tidak ditemukan atau bukan milik Anda'
            ], 404);
        }

        // Cek apakah sudah didistribusikan
        $is_distributed = $this->db->get_where('distribusi_barang', ['id_barang' => $barang->id_barang])->num_rows();
        if ($is_distributed > 0) {
            return $this->response([
                'code' => 403,
                'message' => 'Barang sudah didistribusikan, tidak bisa dihapus'
            ], 403);
        }

        $this->db->where('id_barang', $barang->id_barang);
        $delete = $this->db->delete('barang_donasi');

        return $delete
            ? $this->response(['code' => 200, 'message' => 'Barang berhasil dihapus'], 200)
            : $this->response(['code' => 500, 'message' => 'Gagal menghapus barang'], 500);

    }

}
?>
