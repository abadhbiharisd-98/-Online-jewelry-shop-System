<?php
include 'db_connect.php';
$res = db_safe_query($conn, "SELECT * FROM categories where id = ".intval($_GET['id'] ?? 0));
$qry = ($res && $res instanceof mysqli_result && $res->num_rows > 0) ? $res->fetch_array() : [];
foreach($qry as $k => $v){
	if(!is_numeric($k)) $$k = $v;
}
include 'new_category.php';
?>