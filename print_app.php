<?php
require 'connect.php';
$id = $_GET['id'];
$sql = "SELECT * FROM students WHERE id = $id";
$result = $conn->query($sql);
$row = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html>
<head>
<title>ใบสมัคร <?php echo $row['firstname']; ?></title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Sarabun', sans-serif; padding: 20px; }
    .page { width: 21cm; min-height: 29.7cm; margin: 0 auto; border: 1px solid #ddd; padding: 1cm; background: white; }
    .header { text-align: center; margin-bottom: 20px; }
    .photo-box { width: 3cm; height: 4cm; border: 1px solid #000; position: absolute; top: 1cm; right: 1cm; }
    .photo-box img { width: 100%; height: 100%; object-fit: cover; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    td { padding: 5px; vertical-align: top; }
    .label { font-weight: bold; }
    
    @media print {
        body { background: none; padding: 0; }
        .page { border: none; margin: 0; }
        .no-print { display: none; }
    }
</style>
</head>
<body>
<div style="text-align:center; margin-bottom:10px;" class="no-print">
    <button onclick="window.print()" style="padding:10px 20px; cursor:pointer;">🖨️ พิมพ์ใบสมัคร</button>
</div>
<div class="page" style="position:relative;">
    <div class="photo-box">
        <?php if($row['img1']) echo "<img src='".$row['img1']."'>"; else echo "<div style='text-align:center; padding-top:1.5cm;'>รูปถ่าย</div>"; ?>
    </div>
    <div class="header">
        <h3>ใบสมัครเข้าเรียนโครงการห้องเรียน พสวท. (สู่ความเป็นเลิศ)</h3>
        <h4>ประจำปีการศึกษา 2568</h4>
    </div>
    <p style="text-align:right; margin-right:3.5cm;"><b>เลขที่ใบสมัคร:</b> <?php echo $row['student_code']; ?></p>
    <table style="margin-top: 30px;">
        <tr><td colspan="2"><span class="label">ลำดับประกาศ สสวท.:</span> <?php echo $row['ipst_order']; ?></td></tr>
        <tr><td width="60%"><span class="label">ชื่อ-สกุล:</span> <?php echo $row['prefix'].$row['firstname'].' '.$row['lastname']; ?></td>
            <td><span class="label">เลขบัตรประชาชน:</span> <?php echo $row['idcard']; ?></td></tr>
        <tr><td><span class="label">วันเกิด:</span> <?php echo $row['birthday']; ?></td>
            <td><span class="label">เบอร์โทร:</span> <?php echo $row['phone']; ?></td></tr>
        <tr><td colspan="2"><span class="label">ที่อยู่:</span> <?php echo $row['address_full']; ?></td></tr>
    </table>
    <hr>
    <table>
        <tr><td><span class="label">โรงเรียนเดิม:</span> <?php echo $row['school_old']; ?></td>
            <td><span class="label">เกรดเฉลี่ย (GPAX):</span> <?php echo $row['gpa']; ?></td></tr>
        <tr><td colspan="2"><span class="label">ข้อมูลผู้ปกครอง:</span> <?php echo $row['parent_info']; ?></td></tr>
    </table>
    <div style="margin-top: 50px; text-align: center;">
        <p>ขอรับรองว่าข้อมูลข้างต้นเป็นความจริงทุกประการ</p>
        <br><br>
        <p>ลงชื่อ ........................................................... นักเรียน</p>
        <p>( <?php echo $row['prefix'].$row['firstname'].' '.$row['lastname']; ?> )</p>
    </div>
</div>
</body>
</html>
