<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require APPPATH . '/libraries/REST_Controller.php';
use Restserver\Libraries\REST_Controller;

class Kategori_barang extends REST_Controller {

    function __construct($config = 'rest') {
        parent::__construct($config);
        $this->load->driver('cache', ['adapter' => 'apc', 'backup' => 'file']);
    }

    public function index_get() {
        $id_kategori = $this->get('id_kategori');
        $result = [];

        if ($id_kategori === NULL) {
            // Ambil semua kategori
            $data = $this->db->get('kategori_barang')->result();
            $last_update = $this->db->select_max('last_update')->get('kategori_barang')->row()->last_update ?? '';

            foreach ($data as $row) {
                $result[] = [
                    'id_kategori'   => $row->id_kategori,
                    'nama_kategori' => $row->nama_kategori,
                    '_links' => [
                        (object)[
                            'href' => 'kategori_barang?id_kategori=' . $row->id_kategori,
                            'rel'  => 'barang_by_kategori',
                            'type' => 'GET'
                        ]
                    ]
                ];
            }

        } else {
            // Ambil barang berdasarkan kategori tertentu
            $this->db->select('b.id_barang, b.nama_barang, b.kondisi, b.tanggal_donasi, k.nama_kategori, b.last_update');
            $this->db->from('barang_donasi b');
            $this->db->join('kategori_barang k', 'k.id_kategori = b.id_kategori');
            $this->db->where('b.id_kategori', $id_kategori);
            $data = $this->db->get()->result();

            if (empty($data)) {
                return $this->response([
                    'code' => 404,
                    'message' => 'Kategori atau data barang tidak ditemukan',
                    'data' => null
                ], 404);
            }

            $last_update = $data[0]->last_update ?? '';

            foreach ($data as $row) {
                $result[] = [
                    'id_barang'      => $row->id_barang,
                    'nama_barang'    => $row->nama_barang,
                    'kondisi'        => $row->kondisi,
                    'tanggal_donasi' => $row->tanggal_donasi,
                    'nama_kategori'  => $row->nama_kategori,
                    '_links' => [
                        (object)[
                            'href' => 'barang?id_barang=' . $row->id_barang,
                            'rel'  => 'detail_barang',
                            'type' => 'GET'
                        ]
                    ]
                ];
            }
        }

        // Caching dan ETag
        $etag = hash('sha256', $last_update);
        $this->output->set_header('ETag: ' . $etag);
        $this->output->set_header('Cache-Control: must-revalidate');

        if ($this->input->get_request_header('If-None-Match') === $etag) {
            $this->output->set_status_header(304);
            $this->output->set_header("X-Message: Data tidak berubah (cache aktif)");
            return;
        }

        return $this->response([
            'took'    => $_SERVER["REQUEST_TIME_FLOAT"],
            'code'    => 200,
            'message' => 'Berhasil mengambil data',
            'data'    => $result
        ], 200);
    }
}
