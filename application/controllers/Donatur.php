<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once FCPATH . 'vendor/autoload.php';
require APPPATH . '/libraries/REST_Controller.php';
require APPPATH . '/libraries/Authorization_Token.php';

use Restserver\Libraries\REST_Controller;

class Donatur extends REST_Controller {

    protected $user_data;
    protected $auth;

    function __construct($config = 'rest') {
        parent::__construct($config);
        $this->load->driver('cache', ['adapter' => 'apc', 'backup' => 'file']);
        $this->auth = new Authorization_Token();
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

    // GET /donatur - hanya data donatur miliknya sendiri
    public function index_get() {
        $this->authorize();

        $id_user = $this->user_data->id_user;

        // Ambil data donatur berdasarkan id_user dari token
        $this->db->where('id_user', $id_user);
        $donatur = $this->db->get('donatur')->row();

        if ($donatur) {
            $data_output = [
                "id_donatur" => $donatur->id_donatur,
                "nama"       => $donatur->nama,
                "alamat"     => $donatur->alamat,
                "email"      => $donatur->email,
                "kontak"     => $donatur->kontak,
                "_links"     => [
                    (object)[
                        "href" => "barang?id_donatur={$donatur->id_donatur}",
                        "rel"  => "barang_donasi",
                        "type" => "GET"
                    ]
                ]
            ];

            // Caching menggunakan ETag
            $last_update = $donatur->last_update;
            if ($last_update !== null) {
                $etag = hash('sha256', $last_update);
                $this->cache->save($etag, $data_output, 300);
                $this->output->set_header('ETag: ' . $etag);
                $this->output->set_header('Cache-Control: must-revalidate');

                if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
                    $this->output->set_status_header(304);
                    $this->output->set_header('X-Message: Data tidak berubah');
                    return;
                }
            }

            $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 200,
                "message" => "Data donatur berhasil diambil",
                "data"    => $data_output
            ], 200);

        } else {
            $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 404,
                "message" => "Data donatur tidak ditemukan",
                "data"    => null
            ], 404);
        }
    }

    // PUT /donatur - edit data donatur sendiri
    public function index_put() {
        $this->authorize();

        $id_user = $this->user_data->id_user;

        // Cek apakah data donatur dengan id_user tersebut ada
        $this->db->where('id_user', $id_user);
        $donatur = $this->db->get('donatur')->row();

        if (!$donatur) {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 404,
                "message" => "Data donatur tidak ditemukan"
            ], 404);
        }

        $data = [
            'nama'        => $this->put('nama') ?? $donatur->nama,
            'alamat'      => $this->put('alamat') ?? $donatur->alamat,
            'kontak'      => $this->put('kontak') ?? $donatur->kontak,
            'last_update' => date('Y-m-d H:i:s')
        ];

        $this->db->where('id_user', $id_user);
        $update = $this->db->update('donatur', $data);

        if ($update) {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 200,
                "message" => "Data donatur berhasil diperbarui"
            ], 200);
        } else {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 500,
                "message" => "Gagal memperbarui data donatur"
            ], 500);
        }
    }
}
?>
