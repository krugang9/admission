import {appUrl} from '../lib.js';
const node = (tag, text = '', attrs = {}) => {
  const element = document.createElement(tag);
  element.textContent = text;
  for (const [name, value] of Object.entries(attrs)) element.setAttribute(name, value);
  return element;
};
function input(parent, name, label, value = '', options = {}) {
  const wrapper = node('label', label);
  const element = node(options.choices ? 'select' : 'input');
  if (options.choices) for (const [value, text] of options.choices) element.add(new Option(text, value));
  else { element.type = options.type || 'text'; element.maxLength = options.max || 255; }
  element.name = name;
  element.value = value ?? '';
  element.required = !!options.required;
  wrapper.append(element);
  parent.append(wrapper);
  return element;
}
function hidden(parent, name, value = '') {
  const element = node('input', '', { type: 'hidden', name });
  element.value = value ?? '';
  parent.append(element);
  return element;
}
function phoneInput(parent, name, label, value = '', required = false) {
  const phone = input(parent, name, label, String(value || '').replace(/[^0-9]/g, ''), { required, max: 20, type: 'tel' });
  phone.inputMode = 'numeric';
  phone.pattern = '[0-9]+';
  phone.placeholder = 'กรอกเบอร์โทรเป็นตัวเลขเท่านั้น';
  phone.addEventListener('input', () => { phone.value = phone.value.replace(/[^0-9]/g, ''); });
  return phone;
}
function section(form, title) {
  const box = node('fieldset');
  box.append(node('legend', title));
  form.append(box);
  return box;
}

export function renderBirthDate(parent, name, value = '') {
  const group = node('div', '', { class: 'birth-date-field', role: 'group', 'aria-label': 'วันเดือนปีเกิด พ.ศ.' });
  group.append(node('span', 'วันเดือนปีเกิด (พ.ศ.) *', { class: 'birth-date-title' }));
  const row = node('div', '', { class: 'birth-date-controls' });
  const day = input(row, name + '_day', 'วันที่', '', { required: true, choices: [['', 'วันที่']] });
  const months = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
  const month = input(row, name + '_month', 'เดือน', '', { required: true, choices: [['', 'เดือน'], ...months.map((m, i) => [String(i + 1), m])] });
  const now = new Date();
  const currentYear = now.getFullYear();
  const years = Array.from({ length: 121 }, (_, i) => [String(currentYear - i), String(currentYear - i + 543)]);
  const year = input(row, name + '_year', 'ปี พ.ศ.', '', { required: true, choices: [['', 'ปี พ.ศ.'], ...years] });
  const saved = hidden(group, name);
  function days() {
    const previous = day.value;
    const count = month.value ? new Date(Date.UTC(Number(year.value) || 2000, Number(month.value), 0)).getUTCDate() : 31;
    day.replaceChildren(new Option('วันที่', ''), ...Array.from({ length: count }, (_, i) => new Option(String(i + 1), String(i + 1))));
    day.value = Number(previous) <= count ? previous : '';
  }
  function sync() {
    year.setCustomValidity('');
    saved.value = '';
    if (!day.value || !month.value || !year.value) return;
    const iso = `${year.value}-${month.value.padStart(2, '0')}-${day.value.padStart(2, '0')}`;
    const today = `${currentYear}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    if (iso > today) { year.setCustomValidity('วันเกิดต้องไม่เป็นวันที่ในอนาคต'); return; }
    saved.value = iso;
  }
  day.addEventListener('change', sync);
  for (const select of [month, year]) select.addEventListener('change', () => { days(); sync(); });
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
  if (match) {
    if (!years.some(([y]) => y === match[1])) year.add(new Option(String(Number(match[1]) + 543), match[1]));
    year.value = match[1]; month.value = String(Number(match[2])); days(); day.value = String(Number(match[3])); sync();
  } else days();
  group.append(row);
  parent.append(group);
  return saved;
}

let addressesPromise;
function addresses() {
  if (!addressesPromise) addressesPromise = fetch(appUrl('/assets/data/thai-addresses.json'))
    .then(response => { if (!response.ok) throw Error('address data'); return response.json(); })
    .catch(error => { addressesPromise = undefined; throw error; });
  return addressesPromise;
}
function addressFields(form, values) {
  const box = section(form, 'ที่อยู่');
  const searchRow = node('div', '', { class: 'address-search-row' });
  const postcode = input(searchRow, 'zipcode', 'รหัสไปรษณีย์', values.zipcode, { max: 5 });
  postcode.inputMode = 'numeric'; postcode.pattern = '[0-9]{5}'; postcode.placeholder = 'กรอก 5 หลักเพื่อค้นหาที่อยู่';
  const status = node('p', '', { class: 'address-hint', role: 'status', 'aria-live': 'polite' });
  const manual = node('button', 'กรอกที่อยู่เอง', { type: 'button', class: 'secondary' });
  searchRow.append(manual);
  box.append(searchRow, status);
  const grid = node('div', '', { class: 'grid address-location-grid' });
  const selects = {};
  const labels = { province: 'จังหวัด', amphoe: 'อำเภอ / เขต', district: 'ตำบล / แขวง' };
  for (const key of Object.keys(labels)) selects[key] = input(grid, key, labels[key], values[key], {
    choices: [['', '-- กรุณาเลือก --'], ...(values[key] ? [[values[key], values[key]]] : [])]
  });
  box.append(grid);
  const details = node('div', '', { class: 'grid' });
  for (const [key, label, max] of [['house_no','บ้านเลขที่',30],['village_no','หมู่ที่',20],['village','หมู่บ้าน',150],['road','ถนน',150],['alley','ซอย',150]]) input(details, key, label, values[key], { max });
  box.append(details);
  let rows = [], request = 0, manualMode = false;
  const unique = (items, position) => [...new Set(items.map(row => row[position]))].sort((a, b) => a.localeCompare(b, 'th'));
  function fill(key, options, preferred = '') {
    selects[key].replaceChildren(new Option('-- กรุณาเลือก --', ''), ...options.map(text => new Option(text, text)));
    selects[key].value = options.includes(preferred) ? preferred : options.length === 1 ? options[0] : '';
  }
  function subdistrict(preferred = '') {
    fill('district', unique(rows.filter(r => r[1] === selects.province.value && r[2] === selects.amphoe.value), 3), preferred);
  }
  function district(preferred = '', sub = '') {
    fill('amphoe', unique(rows.filter(r => r[1] === selects.province.value), 2), preferred);
    subdistrict(sub);
  }
  selects.province.onchange = () => district();
  selects.amphoe.onchange = () => subdistrict();
  function useManual() {
    if (manualMode) return;
    manualMode = true; request++;
    for (const key of Object.keys(selects)) {
      const old = selects[key], text = node('input', '', { type: 'text', name: key, maxlength: '100' });
      text.value = old.value; text.disabled = old.disabled; old.replaceWith(text); selects[key] = text;
    }
    manual.hidden = true;
    status.textContent = 'กรอกจังหวัด อำเภอ และตำบลตามที่อยู่จริงได้เลย';
  }
  manual.onclick = useManual;
  async function search(preserve = false) {
    if (manualMode) return;
    const ticket = ++request, code = postcode.value;
    if (!preserve) for (const key of Object.keys(selects)) fill(key, []);
    if (!/^[0-9]{5}$/.test(code)) { status.textContent = 'กรอกรหัสไปรษณีย์ 5 หลักเพื่อเลือกจังหวัด อำเภอ และตำบล'; return; }
    status.textContent = 'กำลังค้นหาที่อยู่…';
    try {
      const data = await addresses();
      if (request !== ticket || manualMode) return;
      rows = data.filter(r => r[0] === code);
      if (!rows.length) { status.textContent = 'ไม่พบรหัสไปรษณีย์นี้ กรุณาตรวจสอบ หรือเลือกกรอกที่อยู่เอง'; return; }
      if (preserve && !rows.some(r => (!values.province || r[1] === values.province) && (!values.amphoe || r[2] === values.amphoe) && (!values.district || r[3] === values.district))) {
        useManual();
        status.textContent = 'คงที่อยู่เดิมไว้ให้ตรวจสอบ เนื่องจากไม่ตรงกับรายการของรหัสไปรษณีย์นี้';
        return;
      }
      fill('province', unique(rows, 1), preserve ? values.province : '');
      district(preserve ? values.amphoe : '', preserve ? values.district : '');
      status.textContent = 'เลือกจังหวัด อำเภอ และตำบลให้ตรงกับที่อยู่ของคุณ';
    } catch { if (ticket === request) status.textContent = 'โหลดข้อมูลที่อยู่ไม่สำเร็จ สามารถเลือกกรอกที่อยู่เองได้'; }
  }
  postcode.addEventListener('input', () => search());
  if (postcode.value) search(true);
  else status.textContent = 'กรอกรหัสไปรษณีย์ 5 หลักเพื่อเลือกจังหวัด อำเภอ และตำบล';
}

function contactFields(form, values) {
  const box = section(form, 'ข้อมูลผู้ปกครอง — กรุณากรอกคำนำหน้า'); box.classList.add('guardian-fields');
  const contacts = {};
  function contact(key, title) {
    const row = node('div', '', { class: 'guardian-row' });
    const fullName = values[key] || '';
    const name = input(row, key, 'ชื่อ–สกุล ' + title + ' *', fullName, { required: true, max: 255 });
    name.placeholder = 'กรอกคำนำหน้าและชื่อ–สกุล';
    const occupation = input(row, key + '_occupation', 'อาชีพ *', values[key + '_occupation'], { required: true, max: 150 });
    const phone = phoneInput(row, key + '_phone', 'เบอร์โทร *', values[key + '_phone'], true);
    box.append(row);
    return contacts[key] = { row, name, occupation, phone };
  }
  contact('father', 'บิดา'); contact('mother', 'มารดา');
  const chooser = node('div', '', { class: 'guardian-choice', role: 'group', 'aria-label': 'เลือกผู้ปกครอง' });
  chooser.append(node('strong', 'ข้อมูลผู้ปกครองคือ:'));
  for (const [value, title] of [['father', 'บิดา'], ['mother', 'มารดา'], ['other', 'บุคคลอื่น (กรอกเอง)']]) {
    const label = node('label'), radio = node('input', '', { type: 'radio', name: 'guardian_source', value });
    radio.checked = value === 'other'; label.append(radio, document.createTextNode(' ' + title)); chooser.append(label);
  }
  box.append(chooser);
  const guardian = contact('parent', 'ผู้ปกครอง');
  const relation = input(box, 'relationship', 'ความสัมพันธ์ *', values.relationship, { required: true, max: 100 });
  relation.placeholder = 'เช่น บิดา มารดา ปู่ ย่า';
  let selected = 'other', manual;
  const keys = ['name', 'occupation', 'phone'];
  function syncGuardian() {
    if (selected === 'other') return;
    const source = contacts[selected];
    for (const key of keys) guardian[key].value = source[key].value;
    relation.value = selected === 'father' ? 'บิดา' : 'มารดา';
  }
  chooser.onchange = event => {
    if (event.target.name !== 'guardian_source') return;
    if (selected === 'other') manual = Object.fromEntries([...keys.map(k => [k, guardian[k].value]), ['relationship', relation.value]]);
    selected = event.target.value;
    for (const key of ['name', 'occupation', 'phone']) guardian[key].readOnly = selected !== 'other';
    relation.readOnly = selected !== 'other';
    if (selected === 'other') { for (const key of keys) guardian[key].value = manual[key]; relation.value = manual.relationship; }
    else syncGuardian();
  };
  for (const key of ['father', 'mother']) {
    contacts[key].row.addEventListener('input', syncGuardian);
    contacts[key].row.addEventListener('change', syncGuardian);
  }
}

export function renderApplicantFields(form, values = {}) {
  const student = section(form, 'ข้อมูลนักเรียน'), grid = node('div', '', { class: 'grid' });
  input(grid, 'prefix', 'คำนำหน้า *', values.prefix, { required: true, choices: [['', '-- เลือกคำนำหน้า --'], ...['เด็กชาย','เด็กหญิง','นาย','นางสาว'].map(p => [p, p])] });
  input(grid, 'name', 'ชื่อ *', values.name, { required: true, max: 150 });
  input(grid, 'lastname', 'นามสกุล *', values.lastname, { required: true, max: 150 });
  renderBirthDate(grid, 'birthday', values.birthday);
  for (const [key, label, max] of [['race','เชื้อชาติ',100],['nationality','สัญชาติ',100],['religion','ศาสนา',100]]) input(grid, key, label, values[key], { max });
  input(grid, 'blood_group', 'กรุ๊ปเลือด', values.blood_group || 'ไม่ระบุ', { choices: ['A','B','AB','O','ไม่ระบุ'].map(value => [value, value]) });
  phoneInput(grid, 'student_phone', 'โทรศัพท์นักเรียน', values.student_phone);
  student.append(grid);
  // Keep historical values when editing, without exposing removed controls.
  for (const key of ['disability', 'district1', 'amphoe1', 'zipcode1', 'gpa']) if (values[key] != null) hidden(form, key, values[key]);
  addressFields(form, values);
  const education = section(form, 'สถานศึกษาเดิม'), schoolGrid = node('div', '', { class: 'grid' });
  input(schoolGrid, 'school', 'โรงเรียนเดิม (ไม่ต้องใส่คำว่า “โรงเรียน”)', values.school, { max: 255 });
  input(schoolGrid, 'province1', 'จังหวัด', values.province1, { max: 100 });
  education.append(schoolGrid);
  contactFields(form, values);
}
