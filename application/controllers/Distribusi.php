<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once FCPATH . 'vendor/autoload.php';
require APPPATH . '/libraries/REST_Controller.php';
require APPPATH . '/libraries/Authorization_Token.php';

use Restserver\Libraries\REST_Controller;

class Distribusi extends REST_Controller {

    protected $auth;
    protected $user_data;

    function __construct($config = 'rest') {
        parent::__construct($config);
        $this->load->driver('cache', array('adapter' => 'apc', 'backup' => 'file'));
        $this->auth = new Authorization_Token();
    }

    private function authorize() {
        $this->user_data = $this->auth->validateToken();
        if (!$this->user_data) {
            $this->response(['message' => 'Unauthorized'], 401);
            exit;
        }
    }

    public function index_post() {
        $this->authorize();

        if (!in_array($this->user_data->role, ['donatur', 'penerima'])) {
            return $this->response([
                'code' => 403,
                'message' => 'Forbidden: Role tidak diizinkan'
            ], 403);
        }

        $id_barang = $this->post('id_barang');
        $id_penerima = $this->post('id_penerima');
        $tanggal_distribusi = $this->post('tanggal_distribusi');
        $keterangan = $this->post('keterangan');

        if (!$id_barang || !$id_penerima || !$tanggal_distribusi) {
            return $this->response([
                'code' => 400,
                'message' => 'id_barang, id_penerima, dan tanggal_distribusi wajib diisi'
            ], 400);
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_distribusi)) {
            return $this->response([
                'code' => 400,
                'message' => 'Format tanggal_distribusi tidak valid (YYYY-MM-DD)'
            ], 400);
        }

        $barang = $this->db->get_where('barang_donasi', ['id_barang' => $id_barang])->row();
        if (!$barang) {
            return $this->response(['code' => 404, 'message' => 'Barang donasi tidak ditemukan'], 404);
        }

        $penerima = $this->db->get_where('penerima', ['id_penerima' => $id_penerima])->row();
        if (!$penerima) {
            return $this->response(['code' => 404, 'message' => 'Penerima tidak ditemukan'], 404);
        }

        // Idempotency check
        if ($this->db->get_where('distribusi_barang', ['id_barang' => $id_barang])->num_rows() > 0) {
            return $this->response([
                'code' => 409,
                'message' => 'Distribusi untuk barang ini sudah dicatat'
            ], 409);
        }

        $data = [
            'id_barang' => $id_barang,
            'id_penerima' => $id_penerima,
            'tanggal_distribusi' => $tanggal_distribusi,
            'keterangan' => $keterangan,
            'last_update' => date('Y-m-d H:i:s')
        ];

        if ($this->db->insert('distribusi_barang', $data)) {
            return $this->response(['code' => 201, 'message' => 'Distribusi barang berhasil dicatat'], 201);
        } else {
            return $this->response(['code' => 502, 'message' => 'Gagal mencatat distribusi barang'], 502);
        }
    }

    public function index_put() {
        $this->authorize();

        $input_data = json_decode(file_get_contents('php://input'), true);

        if ($this->user_data->role !== 'donatur') {
            return $this->response(['code' => 403, 'message' => 'Hanya donatur yang boleh mengedit distribusi'], 403);
        }

        if (!isset($input_data['id_distribusi']) || empty($input_data['id_distribusi'])) {
            return $this->response(['code' => 400, 'message' => 'ID distribusi wajib diisi'], 400);
        }

        $id_distribusi = $input_data['id_distribusi'];
        $tanggal_distribusi = $input_data['tanggal_distribusi'] ?? null;
        $keterangan = $input_data['keterangan'] ?? null;

        $this->db->where('id_distribusi', $id_distribusi);
        $data = [
            'tanggal_distribusi' => $tanggal_distribusi,
            'keterangan' => $keterangan,
            'last_update' => date('Y-m-d H:i:s')
        ];

        if ($this->db->update('distribusi_barang', $data)) {
            return $this->response(['code' => 200, 'message' => 'Distribusi berhasil diperbarui'], 200);
        } else {
            return $this->response(['code' => 500, 'message' => 'Gagal memperbarui distribusi'], 500);
        }
    }

    public function index_get() {
        $id = $this->get('id_distribusi');
        $distribusi = [];

        if ($id === null) {
            // Ambil semua data distribusi
            $result = $this->db->get('distribusi_barang')->result();

            // Ambil last update global
            $last_update = $this->db->select_max('last_update')->get('distribusi_barang')->row()->last_update ?? '';
            $etag = hash('sha256', $last_update);

            // ETag Check
            if ($this->input->get_request_header('If-None-Match') === $etag) {
                $this->output->set_status_header(304);
                $this->output->set_header("X-Message: Data tidak berubah (cache aktif)");
                $this->output->set_header("ETag: $etag");
                return;
            }

            foreach ($result as $row) {
                $distribusi[] = [
                    "id_distribusi"      => $row->id_distribusi,
                    "tanggal_distribusi" => $row->tanggal_distribusi,
                    "keterangan"         => $row->keterangan,
                    "id_barang"          => $row->id_barang,
                    "id_penerima"        => $row->id_penerima,
                    "_links"             => [
                        (object)[
                            "href" => "barang?id_barang={$row->id_barang}",
                            "rel"  => "barang_donasi",
                            "type" => "GET"
                        ],
                        (object)[
                            "href" => "penerima?id_penerima={$row->id_penerima}",
                            "rel"  => "penerima",
                            "type" => "GET"
                        ],
                        (object)[
                            "href" => "distribusi?id_distribusi={$row->id_distribusi}",
                            "rel"  => "self",
                            "type" => "GET"
                        ]
                    ]
                ];
            }

            $this->output->set_header("ETag: $etag");
            $this->output->set_header('Cache-Control: must-revalidate');

            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 200,
                "message" => "Data distribusi berhasil diambil",
                "data"    => $distribusi
            ], 200);

        } else {
            // Ambil satu distribusi berdasarkan ID
            $this->db->where('id_distribusi', $id);
            $row = $this->db->get('distribusi_barang')->row();

            if (!$row) {
                return $this->response([
                    "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                    "code"    => 404,
                    "message" => "Distribusi tidak ditemukan",
                    "data"    => null
                ], 404);
            }

            $etag = hash('sha256', $row->last_update ?? '');
            if ($this->input->get_request_header('If-None-Match') === $etag) {
                $this->output->set_status_header(304);
                $this->output->set_header("X-Message: Data tidak berubah (cache aktif)");
                $this->output->set_header("ETag: $etag");
                return;
            }

            $data = [
                "id_distribusi"      => $row->id_distribusi,
                "tanggal_distribusi" => $row->tanggal_distribusi,
                "keterangan"         => $row->keterangan,
                "id_barang"          => $row->id_barang,
                "id_penerima"        => $row->id_penerima,
                "_links"             => [
                    (object)[
                        "href" => "barang?id_barang={$row->id_barang}",
                        "rel"  => "barang_donasi",
                        "type" => "GET"
                    ],
                    (object)[
                        "href" => "penerima?id_penerima={$row->id_penerima}",
                        "rel"  => "penerima",
                        "type" => "GET"
                    ]
                ]
            ];

            $this->output->set_header("ETag: $etag");
            $this->output->set_header('Cache-Control: must-revalidate');

            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 200,
                "message" => "Data distribusi berhasil diambil",
                "data"    => $data
            ], 200);
        }
    }

    public function index_delete() {
        $this->authorize();

        $id_distribusi = $this->delete('id_distribusi');
        if (!$id_distribusi) {
            return $this->response(['code' => 400, 'message' => 'ID distribusi wajib diisi'], 400);
        }

        // Ambil data distribusi
        $distribusi = $this->db->get_where('distribusi_barang', ['id_distribusi' => $id_distribusi])->row();
        if (!$distribusi) {
            return $this->response(['code' => 404, 'message' => 'Distribusi tidak ditemukan'], 404);
        }

        // Ambil data barang dan penerima yang terkait
        $barang = $this->db->get_where('barang_donasi', ['id_barang' => $distribusi->id_barang])->row();
        $penerima = $this->db->get_where('penerima', ['id_penerima' => $distribusi->id_penerima])->row();

        // Ambil donatur berdasarkan id_donatur dari barang
        $donatur = null;
        if ($barang) {
            $donatur = $this->db->get_where('donatur', ['id_donatur' => $barang->id_donatur])->row();
        }

        $allowed = (
            ($this->user_data->role === 'donatur' && $donatur && $donatur->id_user == $this->user_data->id_user) ||
            ($this->user_data->role === 'penerima' && $penerima && $penerima->id_user == $this->user_data->id_user)
        );

        if (!$allowed) {
            return $this->response(['code' => 403, 'message' => 'Anda tidak berhak menghapus distribusi ini'], 403);
        }

        $this->db->where('id_distribusi', $id_distribusi);
        if ($this->db->delete('distribusi_barang')) {
            return $this->response(['code' => 200, 'message' => 'Distribusi berhasil dihapus'], 200);
        } else {
            return $this->response(['code' => 500, 'message' => 'Gagal menghapus distribusi'], 500);
        }
    }

} 
