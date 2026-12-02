<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ระบบรับสมัคร พสวท.</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body { font-family: 'Prompt', sans-serif; background: #f4f6f9; }
    .form-container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); max-width: 900px; margin: 30px auto; }
    .section-title { border-bottom: 2px solid #0d6efd; padding-bottom: 10px; margin-bottom: 20px; color: #0d6efd; font-weight: bold; }
    .preview-img { max-width: 100%; height: 150px; object-fit: cover; display: none; margin-top: 10px; border-radius: 5px; border: 1px solid #ddd; }
  </style>
</head>
<body>
<div class="container">
  <div class="form-container">
    <div class="text-center mb-4">
      <h3 class="fw-bold">ระบบรับสมัครนักเรียน พสวท.</h3>
      <p class="text-muted">กรอกข้อมูลให้ครบถ้วนและถูกต้อง</p>
    </div>
    <form id="registerForm" onsubmit="submitData(event)">
      <h5 class="section-title"><i class="fas fa-user me-2"></i>ข้อมูลนักเรียน</h5>
      <div class="row g-3">
        <div class="col-md-12"><label>ลำดับประกาศ สสวท.</label><input type="text" class="form-control" name="ipst_order" required placeholder="เช่น กลุ่ม 1 ลำดับที่ 5"></div>
        <div class="col-md-3"><label>คำนำหน้า</label>
          <select class="form-select" name="prefix" required><option value="">เลือก</option><option>เด็กชาย</option><option>เด็กหญิง</option><option>นาย</option><option>นางสาว</option></select>
        </div>
        <div class="col-md-4"><label>ชื่อ</label><input type="text" class="form-control" name="firstname" required></div>
        <div class="col-md-5"><label>นามสกุล</label><input type="text" class="form-control" name="lastname" required></div>
        <div class="col-md-6"><label>เลขบัตรประชาชน</label><input type="text" class="form-control" name="idcard" maxlength="13" required></div>
        <div class="col-md-6"><label>วันเกิด</label><input type="date" class="form-control" name="birthday" required></div>
        <div class="col-md-4"><label>เชื้อชาติ</label><input type="text" class="form-control" name="race" value="ไทย"></div>
        <div class="col-md-4"><label>สัญชาติ</label><input type="text" class="form-control" name="nationality" value="ไทย"></div>
        <div class="col-md-4"><label>ศาสนา</label><input type="text" class="form-control" name="religion" value="พุทธ"></div>
        <div class="col-md-12"><label>ที่อยู่ปัจจุบัน</label><textarea class="form-control" name="address_full" rows="2" required></textarea></div>
        <div class="col-md-6"><label>เบอร์โทรศัพท์</label><input type="tel" class="form-control" name="phone" required></div>
      </div>
      <h5 class="section-title mt-4"><i class="fas fa-graduation-cap me-2"></i>ข้อมูลการศึกษา</h5>
      <div class="row g-3">
        <div class="col-md-6"><label>โรงเรียนเดิม</label><input type="text" class="form-control" name="school_old" required></div>
        <div class="col-md-6"><label>เกรดเฉลี่ย (GPAX)</label><input type="text" class="form-control" name="gpa" required></div>
        <div class="col-md-6"><label>ประเภทโรงเรียน</label><select class="form-select" name="school_type"><option>รัฐบาล</option><option>เอกชน</option></select></div>
        <div class="col-md-6"><label>ความพิการ</label><input type="text" class="form-control" name="disability" value="ไม่พิการ"></div>
      </div>
      <h5 class="section-title mt-4"><i class="fas fa-users me-2"></i>ข้อมูลผู้ปกครอง</h5>
      <div class="row g-3">
         <div class="col-md-12"><label>ข้อมูลบิดา</label><input type="text" class="form-control" name="father_info"></div>
         <div class="col-md-12"><label>ข้อมูลมารดา</label><input type="text" class="form-control" name="mother_info"></div>
         <div class="col-md-12"><label>ผู้ปกครอง</label><input type="text" class="form-control" name="parent_info" required></div>
         <div class="col-md-12"><label>ความสัมพันธ์</label><input type="text" class="form-control" name="relationship" placeholder="เช่น บิดา, มารดา, ปู่, ย่า" required></div>
      </div>
      <h5 class="section-title mt-4"><i class="fas fa-cloud-upload-alt me-2"></i>เอกสารหลักฐาน</h5>
      <div class="row text-center">
        <?php $labels = ["รูปนักเรียน", "ทะเบียนบ้าน", "ปพ.1 (หน้า)", "ปพ.1 (หลัง)", "ใบสมัคร พสวท."];
          for($i=1; $i<=5; $i++){ ?>
        <div class="col-md-2 col-6 mb-3">
           <label class="small fw-bold"><?php echo $labels[$i-1]; ?></label>
           <input type="file" class="form-control form-control-sm" name="img<?php echo $i; ?>" accept="image/*" onchange="preview(this, 'p<?php echo $i; ?>')">
           <img id="p<?php echo $i; ?>" class="preview-img">
        </div>
        <?php } ?>
      </div>
      <div class="d-grid gap-2 mt-4"><button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i>บันทึกข้อมูลสมัครเรียน</button></div>
    </form>
  </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
  function preview(input, id) {
    if (input.files && input.files[0]) {
      var reader = new FileReader();
      reader.onload = function(e) { $('#'+id).attr('src', e.target.result).show(); }
      reader.readAsDataURL(input.files[0]);
    }
  }
  function submitData(e) {
    e.preventDefault();
    var formData = new FormData(document.getElementById('registerForm'));
    Swal.fire({ title: 'กำลังบันทึก...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    $.ajax({
      url: 'save_db.php', type: 'POST', data: formData, processData: false, contentType: false,
      success: function(res) {
         try { var data = JSON.parse(res); } catch(e) { var data = {status:'error', message: res}; }
         if(data.status == 'success') {
            Swal.fire({
               icon: 'success', title: 'สำเร็จ', text: 'บันทึกข้อมูลเรียบร้อยแล้ว',
               showDenyButton: true, confirmButtonText: 'พิมพ์ใบสมัคร', denyButtonText: 'ปิด'
            }).then((result) => {
               if (result.isConfirmed) { window.open('print_app.php?id=' + data.id, '_blank'); }
               window.location.reload();
            });
         } else { Swal.fire('Error', data.message, 'error'); }
      },
      error: function() { Swal.fire('Error', 'เชื่อมต่อ Server ไม่ได้', 'error'); }
    });
  }
</script>
</body>
</html>
