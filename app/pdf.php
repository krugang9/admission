<?php
declare(strict_types=1);

function pdfEscape(mixed $value):string {return htmlspecialchars((string)($value??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

function thaiLongDate(?string $date):string {
    if(!$date)return '';$value=new DateTimeImmutable($date);$months=['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    return $value->format('j').' '.$months[(int)$value->format('n')].' พ.ศ. '.((int)$value->format('Y')+543);
}

function pdfRound(string $type):string {return ['SPECIAL'=>'ห้องเรียนพิเศษ','GENERAL'=>'ห้องเรียนทั่วไป','OLD_M3'=>'นักเรียน ม.3 เดิม'][$type]??$type;}

function pdfSubmittedAt(string $utc):string {
    return (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i:s');
}

function pdfSchedule(array $schedule,string $round):string {
    $e='pdfEscape';$lines='';
    foreach(['submission'=>'ยื่นใบสมัคร','exam'=>'สอบคัดเลือก','announcement'=>'ประกาศผล','reporting'=>'รายงานตัว','enrollment'=>'มอบตัว'] as $key=>$label){
        $value=trim((string)($schedule[$key]??''));$lines.='<tr><td style="width:40mm;font-weight:bold;padding:2mm 0">'.$label.'</td><td style="padding:2mm 0;color:#1747b0">'.($value!==''?$e($value):'ยังไม่กำหนด').'</td></tr>';
    }
    return '<div class="schedule"><div class="schedule-title">การสมัครนักเรียน '.$e($round).'</div><div class="schedule-note">ยื่นใบสมัครด้วยตนเอง โดยแต่งกายด้วยชุดนักเรียน</div><table style="width:100%;border-collapse:collapse;font-size:16pt">'.$lines.'</table></div>';
}

function pdfFrameContext(array $data,array $schedule):array {
    $application=$data['application'];$profile=$data['profile'];$address=$data['address'];$education=$data['education'];$contacts=array_column($data['contacts'],null,'contact_type');
    $fullName=trim((string)$profile['prefix'].(string)$profile['first_name'].' '.(string)$profile['last_name']);$round=pdfRound((string)$application['round_type']);$submitted=pdfSubmittedAt((string)$application['created_at']);
    $contact=fn(string $type,string $field)=>(string)($contacts[$type][$field]??'');
    return [
        'application.program_name'=>$application['program_name'],'profile.full_name'=>$fullName,'profile.birth_date_th'=>thaiLongDate($profile['birth_date']??null),'profile.national_id'=>$profile['national_id'],
        'profile.race'=>$profile['race'],'profile.nationality'=>$profile['nationality'],'profile.religion'=>$profile['religion'],'profile.blood_group'=>$profile['blood_group'],'profile.phone'=>$profile['phone'],
        'address.house_no'=>$address['house_no'],'address.village_no'=>$address['village_no'],'address.village'=>$address['village'],'address.road'=>$address['road'],'address.alley'=>$address['alley'],'address.district'=>$address['district'],'address.amphoe'=>$address['amphoe'],'address.province'=>$address['province'],'address.postal_code'=>$address['postal_code'],
        'education.school_name'=>$education['school_name'],'education.school_province'=>$education['school_province'],'education.gpa'=>$education['gpa'],
        'contact.father.name'=>$contact('FATHER','full_name'),'contact.father.occupation'=>$contact('FATHER','occupation'),'contact.father.phone'=>$contact('FATHER','phone'),
        'contact.mother.name'=>$contact('MOTHER','full_name'),'contact.mother.occupation'=>$contact('MOTHER','occupation'),'contact.mother.phone'=>$contact('MOTHER','phone'),
        'contact.guardian.name'=>$contact('GUARDIAN','full_name'),'contact.guardian.occupation'=>$contact('GUARDIAN','occupation'),'contact.guardian.phone'=>$contact('GUARDIAN','phone'),'contact.guardian.relationship'=>$contact('GUARDIAN','relationship'),
        'page1.header'=>'<div class="header page1"><b>ใบสมัครเข้าเรียน-'.$round.'-</b><br>โรงเรียนแก่นนครวิทยาลัย&nbsp;&nbsp;สพม.ขอนแก่น<br>ปีการศึกษา '.$application['year_be'].'&nbsp;&nbsp;ระดับชั้น ม.'.$application['grade'].'<br><span class="submitted">กรอกข้อมูล วันที่ '.$submitted.'</span></div>',
        'page1.admission_code'=>'<div style="font-family:thsarabunnew;font-size:16pt"><b>เลขที่ผู้สมัคร&nbsp;&nbsp;<span style="color:#1747b0">'.pdfEscape($application['admission_code']).'</span></b></div>',
        'page1.applicant_signature'=>'<div style="font-family:thsarabunnew;font-size:16pt;color:#1747b0">('.pdfEscape($fullName).')</div>',
        'page2.header'=>'<div class="header page2"><b>บัตรประจำตัวผู้เข้าสอบ -'.pdfEscape($round).'-</b><br>โรงเรียนแก่นนครวิทยาลัย สพม.ขอนแก่น<br>ปีการศึกษา '.pdfEscape($application['year_be']).' ระดับชั้น ม.'.pdfEscape($application['grade']).'</div>',
        'page2.admission_code'=>'<div style="font-family:thsarabunnew;font-size:16pt">เลขที่ผู้สมัคร<br><b style="color:#1747b0">'.pdfEscape($application['admission_code']).'</b></div>',
        'page2.applicant_signature'=>'<div style="font-family:thsarabunnew;font-size:16pt;color:#1747b0">('.pdfEscape($fullName).')</div>',
        'page2.submitted_at'=>'<div style="font-family:thsarabunnew;font-size:14pt">กรอกข้อมูลวันที่&nbsp;&nbsp;<span style="color:#1747b0">'.pdfEscape($submitted).'</span></div>',
        'page2.schedule'=>pdfSchedule($schedule,$round)
    ];
}

function pdfFontSize(array $frame,string $text):float {
    $base=(float)($frame['font_pt']??16);$length=function_exists('mb_strlen')?mb_strlen(strip_tags($text)):strlen(strip_tags($text));$capacity=max(8,(int)(($frame['width_mm']??30)*1.35));
    if($length>$capacity)$base=max(9,$base*($capacity/$length));return round($base,1);
}

function pdfFrameHtml(array $frame,array $context):string {
    $key=(string)$frame['key'];$value=$context[$key]??'';
    if(str_starts_with($key,'page1.')||str_starts_with($key,'page2.'))return (string)$value;
    $size=pdfFontSize($frame,(string)$value);return '<div class="value" style="font-size:'.$size.'pt;text-align:'.$frame['align'].'">'.pdfEscape($value).'</div>';
}

function pdfFittedText(\Mpdf\Mpdf $pdf,array $frame,string $text):string {
    $size=$frame['key']==='signature'?(float)($frame['font_pt']??14):($frame['key']==='application.program_name'?17.0:18.0);
    $pdf->SetFont('thsarabunnew','',$size);
    $width=$pdf->GetStringWidth($text);
    if($width>(float)$frame['width_mm']-1)$size=max(11.0,$size*((float)$frame['width_mm']-1)/$width);
    return '<table style="width:100%;border-collapse:collapse;margin:0"><tr><td nowrap="nowrap" style="padding:0;font-family:thsarabunnew;color:#1747b0;font-size:'.round($size,2).'pt;text-align:'.$frame['align'].';line-height:1">'.pdfEscape($text).'</td></tr></table>';
}

function renderPdf(array $data,array $schedule,string $token,string $file):void {
    require_once ROOT.'/vendor/autoload.php';$background=ROOT.'/resources/templates/admission_form_a4_2pages.pdf';$mapFile=ROOT.'/resources/templates/field-map-v4.1.json';
    if(!is_file($background)||!is_file($mapFile))throw new RuntimeException('PDF_TEMPLATE_MISSING');
    $map=json_decode((string)file_get_contents($mapFile),true,512,JSON_THROW_ON_ERROR);if(($map['frame_count']??0)!==42||count($map['fields']??[])!==42)throw new RuntimeException('PDF_FIELD_MAP_INVALID');
    $tmp=ROOT.'/storage/tmp';if(!is_dir($tmp)&&!mkdir($tmp,0700,true)&&!is_dir($tmp))throw new RuntimeException('Temporary storage unavailable');
    $options=new \chillerlan\QRCode\QROptions(['outputType'=>\chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,'imageBase64'=>false,'scale'=>8,'quietzoneSize'=>2]);$qr=$tmp.'/'.bin2hex(random_bytes(16)).'.png';
    (new \chillerlan\QRCode\QRCode($options))->render(rtrim(admissionEnv('APP_URL'),'/').'/verify.html?token='.rawurlencode($token),$qr);
    try{
        $fontDirs=(new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'];
        $fontData=(new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
        $fontData['thsarabunnew']=['R'=>'THSarabunNew.ttf','B'=>'THSarabunNew-Bold.ttf','I'=>'THSarabunNew-Italic.ttf','BI'=>'THSarabunNew-BoldItalic.ttf','useOTL'=>0];
        $mpdf=new \Mpdf\Mpdf(['format'=>'A4','margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0,'tempDir'=>$tmp,'fontDir'=>array_merge($fontDirs,[ROOT.'/resources/fonts']),'fontdata'=>$fontData,'default_font'=>'thsarabunnew','default_font_size'=>16,'autoScriptToLang'=>false,'autoLangToFont'=>false]);
        $pages=$mpdf->SetSourceFile($background);if($pages!==2)throw new RuntimeException('PDF_TEMPLATE_NOT_TWO_PAGES');$context=pdfFrameContext($data,$schedule);
        $css='<style>.value{font-family:thsarabunnew;line-height:1.1;color:#1747b0}.filled{color:#1747b0}.header{font-family:thsarabunnew;text-align:center;line-height:1.15;color:#000}.header.page1{font-size:16pt}.header.page1 b{font-size:18pt}.header.page1 .submitted{font-size:14pt}.header.page2{font-size:16pt}.header.page2 b{font-size:18pt}.schedule{font-family:thsarabunnew;font-size:16pt;line-height:1.2;color:#000}.schedule-title{font-size:18pt;font-weight:bold;margin-bottom:2mm}.schedule-note{font-size:16pt;font-weight:bold;margin-bottom:3mm}</style>';
        $mpdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
        for($page=1;$page<=2;$page++){
            $mpdf->AddPage('P','','','','',0,0,0,0,0,0);$template=$mpdf->ImportPage($page);$mpdf->UseTemplate($template,0,0,210,297,true);
            foreach($map['fields'] as $frame){if((int)$frame['page']!==$page)continue;
                if($frame['key']==='page1.header'){$frame['x_mm']=62;$frame['width_mm']=108;$frame['height_mm']=26;}
                if($frame['key']==='profile.full_name')$frame['width_mm']=92;
                if($frame['key']==='profile.birth_date_th'){$frame['x_mm']=156;$frame['width_mm']=41;}
                if($frame['key']==='contact.father.name')$frame['width_mm']=61;
                if($frame['key']==='contact.mother.name')$frame['width_mm']=57;
                if(in_array($frame['key'],['contact.father.phone','contact.mother.phone','contact.guardian.phone'],true)){$frame['x_mm']=175;$frame['width_mm']=25;}
                if($frame['key']==='page2.header'){$frame['x_mm']=43;$frame['y_mm']=46;$frame['width_mm']=128;$frame['height_mm']=21;}
                if($frame['key']==='page2.schedule')$frame['height_mm']=145;
                if($frame['key']==='page2.admission_code'){$frame['x_mm']=10;$frame['y_mm']=65;$frame['width_mm']=31;$frame['height_mm']=19;}
                if($page===2&&$frame['key']==='application.program_name'){$frame['x_mm']=12;$frame['y_mm']=63;$frame['width_mm']=186;$frame['align']='center';}
                if($frame['type']==='image'){$html='<img src="'.pdfEscape($qr).'" style="width:100%;height:100%">';}
                elseif(str_starts_with($frame['key'],'page1.')||str_starts_with($frame['key'],'page2.')){$html=pdfFrameHtml($frame,$context);}
                else{
                    if($page===1){$frame['x_mm']+=1.5;$frame['width_mm']-=1.5;}
                    $html=pdfFittedText($mpdf,$frame,(string)($context[$frame['key']]??''));
                    $frame['height_mm']=5.5;$frame['y_mm']+=($page===1?4.0:5.2);
                }
                if(in_array($frame['key'],['page1.applicant_signature','page2.applicant_signature','page2.admission_code'],true))continue;
                $mpdf->WriteFixedPosHTML($html,(float)$frame['x_mm'],(float)$frame['y_mm'],(float)$frame['width_mm'],(float)$frame['height_mm'],'auto');
            }
            if($page===2){
                $mpdf->SetFillColor(255,255,255);$mpdf->Rect(8,78,193,24,'F');
                $label=pdfFittedText($mpdf,['key'=>'signature','font_pt'=>16,'width_mm'=>38,'align'=>'center'],'เลขที่ผู้สมัคร');
                $mpdf->WriteFixedPosHTML(str_replace('#1747b0','#000000',$label),9,25,38,5.5,'auto');
                $mpdf->WriteFixedPosHTML(pdfFittedText($mpdf,['key'=>'signature','font_pt'=>18,'width_mm'=>38,'align'=>'center'],(string)$data['application']['admission_code']),9,31,38,6,'auto');
                foreach([[12,'ผู้สมัคร',true],[109,'กรรมการรับสมัคร',false]] as [$x,$label,$named]){
                    $signatureLine=pdfFittedText($mpdf,['key'=>'signature','font_pt'=>16,'width_mm'=>89,'align'=>'center'],'ลงชื่อ........................................'.$label);
                    $mpdf->WriteFixedPosHTML(str_replace('#1747b0','#000000',$signatureLine),$x,81,89,7,'auto');
                    $name=$named?'('.$context['profile.full_name'].')':'(........................................)';
                    $mpdf->WriteFixedPosHTML(pdfFittedText($mpdf,['key'=>'signature','width_mm'=>89,'align'=>'center'],$name),$x,89,89,8,'auto');
                }
            }
            if($page===1){
                $setting=one("SELECT setting_value FROM settings WHERE setting_key='application_evidence'");
                $evidence=$setting?json_decode($setting['setting_value'],true):"หนังสือรับรองการเป็นนักเรียน (ปพ.7)\nสำเนาหลักฐานแสดงผลการเรียน (ปพ.1)";
                $lines=array_slice(array_values(array_filter(array_map('trim',explode("\n",(string)$evidence)))),0,3);
                // Clear the complete original evidence/signature block before drawing it again.
                $mpdf->SetFillColor(255,255,255);$mpdf->Rect(9,176.5,192,35,'F');
                $title=pdfFittedText($mpdf,['key'=>'evidence','width_mm'=>181,'align'=>'left'],'หลักฐานที่ใช้ในการสมัคร');
                $mpdf->WriteFixedPosHTML(str_replace('#1747b0','#000000',$title),17,177,181,7,'auto');
                foreach($lines as $i=>$line){
                    $html=pdfFittedText($mpdf,['key'=>'evidence','width_mm'=>180,'align'=>'left'],'□ '.$line);
                    $mpdf->WriteFixedPosHTML(str_replace('#1747b0','#000000',$html),18,183+$i*4.7,180,7,'auto');
                }
                foreach([[17,'ผู้สมัคร',true],[113,'ผู้ปกครอง',false]] as [$x,$label,$named]){
                    $signature=pdfFittedText($mpdf,['key'=>'signature','font_pt'=>16,'width_mm'=>82,'align'=>'center'],'ลงชื่อ........................................'.$label);
                    $mpdf->WriteFixedPosHTML(str_replace('#1747b0','#000000',$signature),$x,205,82,8,'auto');
                    $name=$named?'('.$context['profile.full_name'].')':'(........................................)';
                    $mpdf->WriteFixedPosHTML(pdfFittedText($mpdf,['key'=>'signature','width_mm'=>82,'align'=>'center'],$name),$x,212,82,8,'auto');
                }
            }
        }
        if($mpdf->page!==2)throw new RuntimeException('PDF_OVERFLOW');$mpdf->Output($file,\Mpdf\Output\Destination::FILE);
    }finally{if(is_file($qr))unlink($qr);}
}
