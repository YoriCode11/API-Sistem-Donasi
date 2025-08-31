<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require APPPATH . '/libraries/REST_Controller.php';
use Restserver\Libraries\REST_Controller;
class Shippers extends REST_Controller{

    function __construct($config = 'rest'){
        parent::__construct($config);
    }

    function index_get(){
        $id = $this->get('ID');
        if($id==''){
            $kontak = $this->db->get('Shippers')->result();
        }else{
            $this->db->where('ShipperID', $id);
            $kontak = $this->db->get('Shippers')->result();
        }
        $this->response($kontak, 200);
    }

    public function index_post(){
        $data=["CompanyName"=>$this->post("CompanyName"),
            "Phone"=>$this->post("Phone")
            ];
        $insert = $this->db->insert("shippers",$data);
        if($insert){
            $result = ["took"=>$_SERVER["REQUEST_TIME_FLOAT"],
            "code"=>201,
            "message"=>"Shippers Already Added"];
            $this->response($result, 201);
        }else{
            $result = ["took"=>$_SERVER["REQUEST_TIME_FLOAT"],
            "code"=>500,
            "message"=>"Failed Added"];
            $this->response($result,500);
        }
    }

    public function index_put(){
        $data=["CompanyName"=>$this->put("CompanyName"),
            "Phone"=>$this->put("Phone")
            ];
        $this->db->where("ShipperID",$this->put("ShipperID"));
        $update = $this->db->update("shippers",$data);
        if($update){
            $result = ["took"=>$_SERVER["REQUEST_TIME_FLOAT"],
            "code"=>200,
            "message"=>"Shippers Already Update"];
            $this->response($result, 200);
        }else{
            $result = ["took"=>$_SERVER["REQUEST_TIME_FLOAT"],
            "code"=>500,
            "message"=>"Failed Update"];
            $this->response($result,500);
        }
    }
}
?>