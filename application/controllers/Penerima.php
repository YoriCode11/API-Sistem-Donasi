<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once FCPATH . 'vendor/autoload.php';
require APPPATH . '/libraries/REST_Controller.php';
require APPPATH . '/libraries/Authorization_Token.php';

use Restserver\Libraries\REST_Controller;

class Penerima extends REST_Controller {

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

        if ($this->user_data->role !== 'penerima') {
            $this->response(['message' => 'Forbidden: Bukan role penerima'], 403);
            exit;
        }
    }

    // GET /penerima - hanya data penerima miliknya sendiri
    public function index_get() {
        $this->authorize();

        $id_user = $this->user_data->id_user;

        // Ambil data penerima berdasarkan id_user dari token
        $this->db->where('id_user', $id_user);
        $penerima = $this->db->get('penerima')->row();

        if ($penerima) {
            $data_output = [
                "id_penerima"   => $penerima->id_penerima,
                "nama_penerima" => $penerima->nama_penerima,
                "alamat"        => $penerima->alamat,
                "kontak"        => $penerima->kontak,
                "_links"        => [
                    (object)[
                        "href" => "barang?id_penerima={$penerima->id_penerima}",
                        "rel"  => "barang_diterima",
                        "type" => "GET"
                    ]
                ]
            ];

            // Caching menggunakan ETag
            $last_update = $penerima->last_update;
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
                "message" => "Data penerima berhasil diambil",
                "data"    => $data_output
            ], 200);
        } else {
            $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 404,
                "message" => "Data penerima tidak ditemukan",
                "data"    => null
            ], 404);
        }
    }

    // PUT /penerima - edit data penerima sendiri
    public function index_put() {
        $this->authorize();
        $id_user = $this->user_data->id_user;

        $this->db->where('id_user', $id_user);
        $penerima = $this->db->get('penerima')->row();

        if (!$penerima) {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 404,
                "message" => "Data penerima tidak ditemukan"
            ], 404);
        }

        $data = [
            'alamat'      => $this->put('alamat') ?? $penerima->alamat,
            'kontak'      => $this->put('kontak') ?? $penerima->kontak,
            'last_update' => date('Y-m-d H:i:s')
        ];

        $this->db->where('id_user', $id_user);
        $update = $this->db->update('penerima', $data);

        if ($update) {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 200,
                "message" => "Data penerima berhasil diperbarui"
            ], 200);
        } else {
            return $this->response([
                "took"    => $_SERVER["REQUEST_TIME_FLOAT"],
                "code"    => 500,
                "message" => "Gagal memperbarui data penerima"
            ], 500);
        }
    }
}
?>
