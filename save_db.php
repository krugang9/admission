<?php
require 'connect.php';

if (!file_exists('uploads')) { mkdir('uploads', 0777, true); }

$ipst = $_POST['ipst_order'];
$prefix = $_POST['prefix'];
$fname = $_POST['firstname'];
$lname = $_POST['lastname'];
$idcard = $_POST['idcard'];
$bday = $_POST['birthday'];

$check = $conn->query("SELECT id FROM students WHERE idcard = '$idcard'");
if($check->num_rows > 0) {
    echo json_encode(['status'=>'error', 'message'=>'เลขบัตรประชาชนนี้สมัครแล้ว']);
    exit;
}

$res = $conn->query("SELECT COUNT(*) as total FROM students");
$row = $res->fetch_assoc();
$code = "69DPSTE-" . sprintf("%03d", $row['total'] + 1);

$imgs = [];
for($i=1; $i<=5; $i++){
    $filename = "";
    if(isset($_FILES['img'.$i]) && $_FILES['img'.$i]['error'] == 0){
        $ext = pathinfo($_FILES['img'.$i]['name'], PATHINFO_EXTENSION);
        $filename = "uploads/" . $idcard . "_img" . $i . "." . $ext;
        move_uploaded_file($_FILES['img'.$i]['tmp_name'], $filename);
    }
    $imgs[] = $filename;
}

$sql = "INSERT INTO students (
    ipst_order, student_code, prefix, firstname, lastname, birthday, idcard, 
    race, nationality, religion, address_full, phone, 
    school_old, gpa, school_type, disability, 
    father_info, mother_info, parent_info, relationship,
    img1, img2, img3, img4, img5
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
$stmt->bind_param("sssssssssssssssssssssssss", 
    $ipst, $code, $prefix, $fname, $lname, $bday, $idcard,
    $_POST['race'], $_POST['nationality'], $_POST['religion'], $_POST['address_full'], $_POST['phone'],
    $_POST['school_old'], $_POST['gpa'], $_POST['school_type'], $_POST['disability'],
    $_POST['father_info'], $_POST['mother_info'], $_POST['parent_info'], $_POST['relationship'],
    $imgs[0], $imgs[1], $imgs[2], $imgs[3], $imgs[4]
);

if($stmt->execute()){
    echo json_encode(['status'=>'success', 'id'=>$conn->insert_id]);
} else {
    echo json_encode(['status'=>'error', 'message'=>$conn->error]);
}
?>
