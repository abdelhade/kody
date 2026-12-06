<?php
include('../includes/connect.php');
require_once('../includes/EntitlesSeeder.php');

$name = $_POST['name']; 
// check
$rowchkname = $conn->query("select * from employees where name = '$name'")->fetch_assoc();
if (isset($rowchkname)){echo "<center><h1 class='bg-danger'>يوجد ادخال بهذا الاسم مسجل مسبقا<br>
	<button onclick='history.go(-1);'>back</button>
	</h1></center>
	" ;die;}
$basmaid = $_POST['basmaid'];   
$password = $_POST['password'];
$ent_tybe = EntitlesSeeder::normalize((int) ($_POST['ent_tybe'] ?? EntitlesSeeder::HOURS_ONLY));
$hash = md5($password);
$number = $_POST['number']; 
$email = $_POST['email'];
$info = $_POST['info'];
$dateofbirth = $_POST['dateofbirth']; 
$gender = $_POST['gender'];
$address = $_POST['address'];
$town = $_POST['town'];
$address2 = $_POST['address2']; 
$dateofhire = $_POST['dateofhire'];
$dateofend = $_POST['dateofend']; 
$salary = (isset($_POST['salary']) && $_POST['salary'] !== '' && is_numeric($_POST['salary'])) ? floatval($_POST['salary']) : 0.00;
$jop = $_POST['jop'];
$department = $_POST['department'];
$joptybe = $_POST['joptybe'];
$joplevel = $_POST['joplevel'];
$shift = $_POST['shift'];
$shift_group_id = !empty($_POST['shift_group_id']) ? (int) $_POST['shift_group_id'] : 'NULL';
$basmaname = $_POST['basmaname'];
$hour_extra = $_POST['hour_extra'];
$day_extra = $_POST['day_extra'];
$calc_type = $_POST['calc_type'] ?? 'monthly';

if ($_FILES['imgs']['size'] !== 0 )  {

$filekvr = $_FILES['imgs']['name'];
$kvr_uploaded_size = $_FILES['imgs']['size'];
$kvr_name = $_FILES['imgs']['tmp_name'];
$arrkvr = explode(".", $filekvr);
$kvr_ext = ($arrkvr['1']);
$allow_ext = ["jpg", "png", "gif", "jpeg"];
if (!in_array($kvr_ext, $allow_ext)) {
	echo $kvr_ext."<h2>الملف المحمل ليس صوره او امتداد غير مسموح به</h2>";
	exit();
}
if ($kvr_uploaded_size > 20000000) {
	echo "<h2>بعض الملفات اكبر من اللازم  20 ميجا بايت </h2>";
	exit();
}
$new_kvr_name = $arrkvr['0'].rand(1, 1000000).".".$arrkvr['1'];
move_uploaded_file($kvr_name, "../assets/$new_kvr_name");


if (isset($_POST['active'])) {
    $active = $_POST['active'];}





$sql ="INSERT INTO employees(name,  info, imgs, email, number, dateofbirth, gender, address, address2, town, jop, department, joptybe, joplevel, dateofhire, dateofend , shift, shift_group_id, salary ,basma_id,password, basma_name ,ent_tybe,hour_extra,day_extra, calc_type ) VALUES ('$name', '$info', '$new_kvr_name', '$email', '$number', '$dateofbirth', '$gender', '$address', '$address2', '$town', '$jop', '$department', '$joptybe', '$joplevel', '$dateofhire', '$dateofend', '$shift', $shift_group_id, '$salary',  '$basmaid',  '$password','$basmaname' , '$ent_tybe','$hour_extra','$day_extra', '$calc_type')";
$conn->query($sql);
$empid = $conn->insert_id;

}else{

	if (isset($_POST['active'])) {
		$active = $_POST['active'];}
	
		$sql ="INSERT INTO employees(name, info, email, number, dateofbirth, gender, address, address2, town, jop, department, joptybe, joplevel, dateofhire, dateofend , shift, shift_group_id, salary ,basma_id,password , basma_name , ent_tybe,hour_extra,day_extra, calc_type) VALUES ('$name', '$info', '$email', '$number', '$dateofbirth', '$gender', '$address', '$address2', '$town', '$jop', '$department', '$joptybe', '$joplevel', '$dateofhire', '$dateofend', '$shift', $shift_group_id, '$salary','$basmaid',  '$password','$basmaname' , '$ent_tybe','$hour_extra','$day_extra', '$calc_type')";
		$conn->query($sql);
		$empid = $conn->insert_id;
			}


// حساب الأب لموظفين (كود 213) — مش رقم id ثابت زي 35
$parentRow = $conn->query("SELECT id FROM acc_head WHERE code = '213' AND COALESCE(isdeleted, 0) = 0 LIMIT 1")->fetch_assoc();
$parentId = (int) ($parentRow['id'] ?? 0);
if ($parentId <= 0) {
	echo "<center><h1 class='bg-danger'>حساب الموظفين (213) غير موجود في دليل الحسابات</h1></center>";
	exit;
}

// آخر كود فرعي تحت 213 لإنشاء الكود التالي
$sqllst = "SELECT code FROM acc_head
           WHERE code LIKE '213%' AND code <> '213' AND COALESCE(isdeleted, 0) = 0
           ORDER BY LENGTH(code) DESC, code DESC LIMIT 1";
$rowlast = $conn->query($sqllst)->fetch_assoc();
$seq = 1;
if ($rowlast && preg_match('/^213(\d+)$/', (string) $rowlast['code'], $m)) {
	$seq = ((int) $m[1]) + 1;
}
$last_id = '213' . sprintf('%03d', $seq);

// إنشاء حساب الموظف في acc_head (كان الـ SQL بيتبني من غير تنفيذ)
$stmtAcc = $conn->prepare(
	"INSERT INTO acc_head (code, aname, is_basic, rentable, is_fund, parent_id, is_stock, secret, kind, isdeleted)
	 VALUES (?, ?, 0, 0, 0, ?, 0, 0, 1, 0)"
);
if ($stmtAcc) {
	$stmtAcc->bind_param('ssi', $last_id, $name, $parentId);
	$stmtAcc->execute();
	$stmtAcc->close();
} else {
	echo "<center><h1 class='bg-danger'>فشل إنشاء حساب الموظف</h1></center>";
	exit;
}

$conn->query("INSERT INTO `process`(`type`) VALUES ('add employee')");

header('location:../employees.php');
