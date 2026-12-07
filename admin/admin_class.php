<?php
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
ini_set('display_errors', 0);
Class Action {
	private $db;

	public function __construct() {
		ob_start();
		include __DIR__ . '/db_connect.php';
		$this->db = isset($conn) && $conn instanceof mysqli ? $conn : null;
	}
	function __destruct() {
		if ($this->db instanceof mysqli) {
			@$this->db->close();
		}
		if (ob_get_level() > 0) {
			@ob_end_flush();
		}
	}

	function login(){
		if (!$this->db) {
			return 3;
		}
		$email = isset($_POST['email']) ? $this->db->real_escape_string(trim((string)$_POST['email'])) : '';
		$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
		$qry = $this->db->query("SELECT *,concat(lastname,', ',firstname,' ',middlename) as name FROM users where email = '".$email."' and password = '".md5($password)."' and type= 1 ");
		if($qry && $qry instanceof mysqli_result && $qry->num_rows > 0){
			foreach ($qry->fetch_array() as $key => $value) {
				if($key != 'password' && !is_numeric($key))
					$_SESSION['login_'.$key] = $value;
			}
			return 1;
		}else{
			return 3;
		}
	}
	function login2(){
		if (!$this->db) {
			return 3;
		}
		$email = isset($_POST['email']) ? $this->db->real_escape_string(trim((string)$_POST['email'])) : '';
		$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
		$qry = $this->db->query("SELECT *,concat(lastname,', ',firstname,' ',middlename) as name FROM users where email = '".$email."' and password = '".md5($password)."' and type= 2 ");
		if($qry && $qry instanceof mysqli_result && $qry->num_rows > 0){
			foreach ($qry->fetch_array() as $key => $value) {
				if($key != 'password' && !is_numeric($key))
					$_SESSION['login_'.$key] = $value;
			}
			return 1;
		}else{
			return 3;
		}
	}
	function logout(){
		session_destroy();
		foreach ($_SESSION as $key => $value) {
			unset($_SESSION[$key]);
		}
		header("location:login.php");
		exit;
	}
	function logout2(){
		session_destroy();
		foreach ($_SESSION as $key => $value) {
			unset($_SESSION[$key]);
		}
		header("location:../index.php");
		exit;
	}

	function save_user(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = "";
		foreach($_POST as $k => $v){
			if(!in_array($k, array('id','cpass')) && !is_numeric($k)){
				if($k =='password')
					$v = md5($v);
				$v = $this->db->real_escape_string((string)$v);
				if(empty($data)){
					$data .= " $k='$v' ";
				}else{
					$data .= ", $k='$v' ";
				}
			}
		}

		$emailEsc = $this->db->real_escape_string((string)($email ?? ''));
		$checkQry = $this->db->query("SELECT * FROM users where email ='$emailEsc' ".(!empty($id) ? " and id != ".intval($id)." " : ''));
		$check = ($checkQry && $checkQry instanceof mysqli_result) ? $checkQry->num_rows : 0;
		if($check > 0){
			return 2;
		}
		if(isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])){
			$fname = strtotime(date('y-m-d H:i')).'_'.basename($_FILES['img']['name']);
			$move = move_uploaded_file($_FILES['img']['tmp_name'],'assets/uploads/'. $fname);
			if ($move) {
				$data .= ", avatar = '".$this->db->real_escape_string($fname)."' ";
			}
		}
		if(empty($id)){
			$save = $this->db->query("INSERT INTO users set $data");
		}else{
			$save = $this->db->query("UPDATE users set $data where id = ".intval($id));
		}

		if($save){
			return 1;
		}
	}
	function signup(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = "";
		foreach($_POST as $k => $v){
			if(!in_array($k, array('id','cpass','terms')) && !is_numeric($k)){
				if($k =='password'){
					if(empty($v))
						continue;
					$v = md5($v);
				}
				$v = $this->db->real_escape_string((string)$v);
				if(empty($data)){
					$data .= " $k='$v' ";
				}else{
					$data .= ", $k='$v' ";
				}
			}
		}

		$emailEsc = $this->db->real_escape_string((string)($email ?? ''));
		$checkQry = $this->db->query("SELECT * FROM users where email ='$emailEsc' ".(!empty($id) ? " and id != ".intval($id)." " : ''));
		$check = ($checkQry && $checkQry instanceof mysqli_result) ? $checkQry->num_rows : 0;
		if($check > 0){
			return 2;
		}
		if(isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])){
			$fname = strtotime(date('y-m-d H:i')).'_'.basename($_FILES['img']['name']);
			$move = move_uploaded_file($_FILES['img']['tmp_name'],'assets/uploads/'. $fname);
			if ($move) {
				$data .= ", avatar = '".$this->db->real_escape_string($fname)."' ";
			}
		}
		if(empty($id)){
			$save = $this->db->query("INSERT INTO users set $data");
		}else{
			$save = $this->db->query("UPDATE users set $data where id = ".intval($id));
		}

		if($save){
			if(empty($id))
				$id = $this->db->insert_id;
			foreach ($_POST as $key => $value) {
				if(!in_array($key, array('id','cpass','password')) && !is_numeric($key))
					$_SESSION['login_'.$key] = $value;
			}
			$_SESSION['login_id'] = $id;
			return 1;
		}
	}
	function update_user(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = "";
		foreach($_POST as $k => $v){
			if(!in_array($k, array('id','cpass','table')) && !is_numeric($k)){
				if($k =='password') {
					if (empty($v)) continue;
					$v = md5($v);
				}
				$v = $this->db->real_escape_string((string)$v);
				if(empty($data)){
					$data .= " $k='$v' ";
				}else{
					$data .= ", $k='$v' ";
				}
			}
		}
		$fname = '';
		if(isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])){
			$fname = strtotime(date('y-m-d H:i')).'_'.basename($_FILES['img']['name']);
			$move = move_uploaded_file($_FILES['img']['tmp_name'],'assets/uploads/'. $fname);
			if ($move) {
				$data .= ", avatar = '".$this->db->real_escape_string($fname)."' ";
			}
		}
		$emailEsc = $this->db->real_escape_string((string)($email ?? ''));
		$checkQry = $this->db->query("SELECT * FROM users where email ='$emailEsc' ".(!empty($id) ? " and id != ".intval($id)." " : ''));
		$check = ($checkQry && $checkQry instanceof mysqli_result) ? $checkQry->num_rows : 0;
		if($check > 0){
			return 2;
		}
		if(empty($id)){
			$save = $this->db->query("INSERT INTO users set $data");
		}else{
			$save = $this->db->query("UPDATE users set $data where id = ".intval($id));
		}

		if($save){
			foreach ($_POST as $key => $value) {
				if($key != 'password' && !is_numeric($key))
					$_SESSION['login_'.$key] = $value;
			}
			if($fname !== '')
				$_SESSION['login_avatar'] = $fname;
			return 1;
		}
	}
	function add_to_cart(){
		if (!$this->db || !isset($_SESSION['login_id'])) return 0;
		extract($_POST);
		$uid = intval($_SESSION['login_id']);
		$pid = intval($product_id ?? 0);
		$cid = intval($colour_id ?? 0);
		$sid = intval($size_id ?? 0);
		$q = intval($qty ?? 1);
		$p = floatval($price ?? 0);

		$data = " user_id = $uid ";
		$data .= ", product_id = $pid ";
		$data .= ", colour_id = $cid ";
		$data .= ", size_id = $sid ";
		$data .= ", qty = $q ";
		$data .= ", price = $p ";
		$check = $this->db->query("SELECT * FROM cart where product_id = $pid and colour_id = $cid and size_id = $sid and user_id = $uid ");
		$id = ($check && $check instanceof mysqli_result && $check->num_rows > 0) ? $check->fetch_array()['id'] : '';
		if(!empty($id))
			$save = $this->db->query("UPDATE cart set qty = qty+$q where id = ".intval($id));
		else
			$save = $this->db->query("INSERT INTO cart set $data");
		if($save){
			return 1;
		}
	}
	function get_cart_count(){
		$data = array();
		$count = 0;
		$data['list'] = array();
		if (!$this->db || !isset($_SESSION['login_id'])) {
			$data['count'] = 0;
			return json_encode($data);
		}
		$uid = intval($_SESSION['login_id']);
		$qry = $this->db->query("SELECT c.*,p.item_code,p.name as pname FROM cart c inner join products p on p.id = c.product_id where c.user_id = $uid");
		if ($qry && $qry instanceof mysqli_result) {
			while ($row = $qry->fetch_array()) {
				$img = array();
				if(isset($row['item_code']) && !empty($row['item_code'])):
					if(is_dir('../assets/uploads/products/'.$row['item_code'])):
						$_fs = scandir('../assets/uploads/products/'.$row['item_code']);
						foreach($_fs as $k => $v):
							if(is_file('../assets/uploads/products/'.$row['item_code'].'/'.$v) && !in_array($v,array('.','..'))):
								$img[] = 'assets/uploads/products/'.$row['item_code'].'/'.$v;
							endif;
						endforeach;
					endif;
				endif;
				$row['img_path'] = isset($img[0]) ? $img[0] : '';
				$data['list'][] = $row;
				$count += $row['qty'];
			}
		}
		$data['count'] = $count;
		return json_encode($data);
	}
	function update_cart(){
		if (!$this->db) return 0;
		extract($_POST);
		$save = $this->db->query("UPDATE cart set qty = ".intval($qty)." where id = ".intval($id));
		if($save){
			return 1;
		}
	}
	function delete_cart(){
		if (!$this->db) return 0;
		extract($_POST);
		$delete = $this->db->query("DELETE FROM cart where id = ".intval($id));
		if($delete){
			return 1;
		}
	}
	function delete_user(){
		if (!$this->db) return 0;
		extract($_POST);
		$delete = $this->db->query("DELETE FROM users where id = ".intval($id));
		if($delete)
			return 1;
	}
	function upload_file(){
		if (!isset($_FILES['file'])) return 0;
		extract($_FILES['file']);
		if($tmp_name != ''){
			$fname = strtotime(date('y-m-d H:i')).'_'.basename($name);
			$move = move_uploaded_file($tmp_name,'../assets/uploads/products/'. $fname);
		}
		if(isset($move) && $move){
			return json_encode(array("status"=>1,"fname"=>$fname));
		}
	}
	function remove_file(){
		extract($_POST);
		if(isset($fname) && is_file('../assets/uploads/products/'.basename($fname)))
			unlink('../assets/uploads/products/'.basename($fname));
		return 1;
	}
	function save_upload(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = " title ='".$this->db->real_escape_string((string)($title ?? ''))."' ";
		$data .= ", description ='".$this->db->real_escape_string(htmlentities(str_replace("'","&#x2019;",(string)($description ?? ''))))."' ";
		$data .= ", user_id ='".intval($_SESSION['login_id'] ?? 0)."' ";
		$data .= ", file_json ='".$this->db->real_escape_string(json_encode($fname ?? []))."' ";
		if(empty($id)){
			$save = $this->db->query("INSERT INTO documents set $data ");
		}else{
			$save = $this->db->query("UPDATE documents set $data where id = ".intval($id));
		}
		if($save){
			return 1;
		}
	}
	function save_category(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = "";
		foreach($_POST as $k => $v){
			if(!in_array($k, array('id')) && !is_numeric($k)){
				$v = $this->db->real_escape_string((string)$v);
				if(empty($data)){
					$data .= " $k='$v' ";
				}else{
					$data .= ", $k='$v' ";
				}
			}
		}

		$nameEsc = $this->db->real_escape_string((string)($name ?? ''));
		$checkQry = $this->db->query("SELECT * FROM categories where name ='$nameEsc' ".(!empty($id) ? " and id != ".intval($id)." " : ''));
		$check = ($checkQry && $checkQry instanceof mysqli_result) ? $checkQry->num_rows : 0;
		if($check > 0){
			return 2;
		}
		if(empty($id)){
			$save = $this->db->query("INSERT INTO categories set $data");
		}else{
			$save = $this->db->query("UPDATE categories set $data where id = ".intval($id));
		}
		if($save){
			return 1;
		}
	}
	function delete_category(){
		if (!$this->db) return 0;
		extract($_POST);
		$delete = $this->db->query("DELETE FROM categories where id = ".intval($id));
		if($delete){
			return 1;
		}
	}
	function save_product(){
		if (!$this->db) return 0;
		extract($_POST);
		$data = "";
		foreach($_POST as $k => $v){
			if(!in_array($k, array('id','dname','fname','size','sid','color','cid','item_code')) && !is_numeric($k)){
				if($k == 'description')
					$v = htmlentities(str_replace("'","&#x2019;",(string)$v));
				if($k == 'price')
					$v = str_replace(',', '', (string)$v);

				$v = $this->db->real_escape_string((string)$v);
				if(empty($data)){
					$data .= " $k='$v' ";
				}else{
					$data .= ", $k='$v' ";
				}
			}
		}
		if(empty($item_code)){
			$i = 0; 
			$chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
			while($i == 0){
				$item_code = substr(str_shuffle($chars), 0, 16);
				if(!is_dir('../assets/uploads/products/'.$item_code)){
					mkdir('../assets/uploads/products/'.$item_code, 0755, true);
					$i = 1;
				}
			}
		}
		$data .= ", item_code='".$this->db->real_escape_string($item_code)."' ";
		
		if(empty($id)){
			$save = $this->db->query("INSERT INTO products set $data");
		}else{
			$save = $this->db->query("UPDATE products set $data where id = ".intval($id));
		}
		if($save){
			if(empty($id))
				$id = $this->db->insert_id;
			$id = intval($id);
			if(isset($size) && is_array($size)){
				foreach ($size as $k => $v) {
					if(!empty($size)){
						$data = " product_id = $id ";
						$data .= ", size = '".$this->db->real_escape_string((string)$v)."' ";
						if(isset($sid[$k]) && intval($sid[$k]) > 0){
							$this->db->query("UPDATE sizes set $data where id = ".intval($sid[$k]));
						}else{
							$this->db->query("INSERT INTO sizes set $data");
							$sid[$k] = $this->db->insert_id;
						}
					}
				}
			}
			if(isset($sid) && is_array($sid)){
				$sids = array_filter(array_map('intval', $sid));
				if(count($sids) > 0){
					$sids = implode(',', $sids);
					$this->db->query("DELETE FROM sizes where id not in ($sids) and product_id = $id ");
				}
			}
			if(isset($color) && is_array($color)){
				foreach ($color as $k => $v) {
					if(!empty($color)){
						$data = " product_id = $id ";
						$data .= ", color = '".$this->db->real_escape_string((string)$v)."' ";
						if(isset($cid[$k]) && intval($cid[$k]) > 0){
							$this->db->query("UPDATE colours set $data where id = ".intval($cid[$k]));
						}else{
							$this->db->query("INSERT INTO colours set $data");
							$cid[$k] = $this->db->insert_id;
						}
					}
				}
			}
			if(isset($cid) && is_array($cid)){
				$cids = array_filter(array_map('intval', $cid));
				if(count($cids) > 0){
					$cids = implode(',', $cids);
					$this->db->query("DELETE FROM colours where id not in ($cids) and product_id = $id ");
				}
			}
			if(isset($fname) && is_array($fname)){
				foreach($fname as $k => $v){
					if(is_file('../assets/uploads/products/'.$v))
						rename('../assets/uploads/products/'.$v, '../assets/uploads/products/'.$item_code.'/'.$v);
				}
			}
			return $id;
		}
	}
	function delete_product(){
		if (!$this->db) return 0;
		extract($_POST);
		$pid = intval($id);
		$prodQry = $this->db->query("SELECT * from products where id = $pid");
		$prod = ($prodQry && $prodQry instanceof mysqli_result) ? $prodQry->fetch_array() : null;
		$delete = $this->db->query("DELETE FROM products where id = $pid");
		if($delete){
			$this->db->query("DELETE FROM sizes where product_id = $pid");
			$this->db->query("DELETE FROM colours where product_id = $pid");
			if($prod && !empty($prod['item_code']) && is_dir('../assets/uploads/products/'.$prod['item_code'])){
				$_f = scandir('../assets/uploads/products/'.$prod['item_code']);
				foreach ($_f as $k => $v) {
					if(is_file('../assets/uploads/products/'.$prod['item_code'].'/'.$v) && !in_array($v, array('.','..'))){
						unlink('../assets/uploads/products/'.$prod['item_code'].'/'.$v);
					}
				}
				rmdir('../assets/uploads/products/'.$prod['item_code']);
			}
			return 1;
		}
	}
	function save_order(){
		if (!$this->db || !isset($_SESSION['login_id'])) return 0;
		extract($_POST);
		$uid = intval($_SESSION['login_id']);
		$data = " user_id = $uid ";
		$data .= ", delivery_address = '".$this->db->real_escape_string((string)($address ?? ''))."' ";
		$i = 0; 
		$chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		while($i == 0){
			$ref_id = substr(str_shuffle($chars), 0, 16);
			$chkQry = $this->db->query("SELECT * FROM orders where ref_id = '$ref_id'");
			$chk = ($chkQry && $chkQry instanceof mysqli_result) ? $chkQry->num_rows : 0;
			if($chk <= 0){
				$i = 1;
			}
		}
		$data .= ", ref_id = '$ref_id' ";
		$save = $this->db->query("INSERT INTO orders set $data");
		if($save){
			$id = $this->db->insert_id;
			$qry = $this->db->query("SELECT * FROM cart where user_id = $uid");
			if ($qry && $qry instanceof mysqli_result) {
				while($row = $qry->fetch_array()){
					$data = " order_id = $id ";
					$data .= ", product_id = ".intval($row['product_id'])." ";
					$data .= ", qty = ".intval($row['qty'])." ";
					$data .= ", price = '".floatval($row['price'])."'";
					$data .= ", colour_id = '".intval($row['colour_id'])."'";
					$data .= ", size_id = '".intval($row['size_id'])."'";
					if($order[] = $this->db->query("INSERT INTO order_items set $data")){
						$this->db->query("DELETE FROM cart where id ='".intval($row['id'])."' ");
					}
				}
			}
			if(isset($order))
				return 1;
		}
	}
	function update_order(){
		if (!$this->db) return 0;
		extract($_POST);
		$save = $this->db->query("UPDATE orders set status = ".intval($status)." where id = ".intval($id));
		if($save)
			return 1;
	}
	function delete_order(){
		if (!$this->db) return 0;
		extract($_POST);
		$oid = intval($id);
		$delete = $this->db->query("DELETE FROM orders where id = ".$oid);
		$delete2 = $this->db->query("DELETE FROM order_items where order_id = ".$oid);
		if($delete && $delete2){
			return 1;
		}
	}
}
