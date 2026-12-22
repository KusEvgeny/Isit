const loginScreen = document.getElementById('login-screen');
const mainScreen = document.getElementById('main-screen');
const loginForm = document.getElementById('login-form');
const equipmentForm = document.getElementById('equipment-form');
const equipmentBody = document.getElementById('equipment-body');
const equipmentTable = document.getElementById('equipment-table');
const messageBox = document.getElementById('message');
const statusFilter = document.getElementById('status-filter');
const searchInput = document.getElementById('search-input');
const STATUS_NAMES = {in_use:'В работе',in_repair:'На ремонте',archived:'В архиве'};
const ERROR_IDS = {title:'title',description:'description',inventory_number:'inventory',category_id:'category',employee_id:'employee'};
let categories = [], employees = [], requestCounter = 0, searchTimer;

function showScreen(name) { loginScreen.hidden = name !== 'login'; mainScreen.hidden = name !== 'main'; }
function escapeHtml(text) { return String(text ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function setError(name,text) { const el = document.getElementById('error-'+name); if (el) el.textContent = text; }
function clearErrors() { document.querySelectorAll('.error').forEach(el => el.textContent = ''); }
function showMessage(text,error=false) { messageBox.textContent=text; messageBox.className=error?'message error-message':'message'; messageBox.hidden=false; }
function handleUnauthorized() { localStorage.removeItem('token'); localStorage.removeItem('user'); showScreen('login'); setError('login','Сессия истекла. Войдите снова.'); }
function describeError(error) { return error.status === undefined ? 'Нет связи с сервером. Проверьте подключение.' : error.message; }

function renderEquipment(items) {
  const user = currentUser();
  equipmentBody.innerHTML = items.map(item => {
    const category = categories.find(c => c.id === item.category_id)?.title || '—';
    const employee = employees.find(e => e.id === item.employee_id)?.name || 'Не назначен';
    let actions = '';
    if (item.status !== 'archived') {
      const next = item.status === 'in_repair' ? 'in_use' : 'in_repair';
      actions += `<button class="status-button" data-id="${item.id}" data-status="${next}">${next === 'in_use' ? 'В работу' : 'В ремонт'}</button> `;
    }
    const target = item.status === 'archived' ? 'in_use' : 'archived';
    actions += `<button class="status-button" data-id="${item.id}" data-status="${target}">${target === 'in_use' ? 'Вернуть' : 'В архив'}</button> `;
    actions += `<button class="ai-button" data-id="${item.id}">Резюме</button> `;
    if (user?.role === 'manager') actions += `<button class="danger delete-button" data-id="${item.id}">Удалить</button>`;
    return `<tr><td>${item.id}</td><td>${escapeHtml(item.inventory_number)}</td><td>${escapeHtml(item.title)}</td><td>${escapeHtml(category)}</td><td>${escapeHtml(STATUS_NAMES[item.status])}</td><td>${escapeHtml(employee)}</td><td>${actions}</td></tr>`;
  }).join('');
  equipmentTable.hidden = items.length === 0;
  document.querySelectorAll('.ai-button').forEach(button => button.addEventListener('click', onSummaryClick));
  document.querySelectorAll('.status-button').forEach(button => button.addEventListener('click',async event => {
    const target = event.currentTarget; target.disabled = true;
    try { await updateEquipment(target.dataset.id,{status:target.dataset.status}); await refreshList(); }
    catch(error) { target.disabled=false; showMessage(describeError(error),true); }
  }));
  document.querySelectorAll('.delete-button').forEach(button => button.addEventListener('click',async event => {
    const target = event.currentTarget;
    if (!confirm('Удалить оборудование №'+target.dataset.id+'?')) return;
    target.disabled=true;
    try { await deleteEquipment(target.dataset.id); await refreshList(); }
    catch(error) { target.disabled=false; showMessage(describeError(error),true); }
  }));
}

async function refreshList() {
  const request = ++requestCounter;
  showMessage('Загрузка…');
  try {
    const items = await getEquipment(statusFilter.value,searchInput.value.trim());
    if (request !== requestCounter) return;
    renderEquipment(items);
    if (items.length) messageBox.hidden=true; else showMessage('Оборудование не найдено.');
  } catch(error) { if (request === requestCounter) { renderEquipment([]); showMessage(describeError(error),true); } }
}

async function openMainScreen() {
  const user = currentUser();
  document.getElementById('user-name').textContent=user.name;
  document.getElementById('user-role').textContent=user.role === 'manager' ? 'Руководитель' : 'Сотрудник';
  showScreen('main');
  try {
    [categories,employees] = await Promise.all([getCategories(),getEmployees()]);
    document.getElementById('equipment-category').innerHTML=categories.map(c=>`<option value="${c.id}">${escapeHtml(c.title)}</option>`).join('');
    document.getElementById('equipment-employee').innerHTML='<option value="">Не назначен</option>'+employees.map(e=>`<option value="${e.id}">${escapeHtml(e.name)}</option>`).join('');
    await refreshList();
  } catch(error) { showMessage(describeError(error),true); }
}

loginForm.addEventListener('submit',async event => {
  event.preventDefault(); clearErrors();
  const button=document.getElementById('login-button'); button.disabled=true;
  try {
    const result=await login(document.getElementById('login-email').value.trim(),document.getElementById('login-password').value);
    localStorage.setItem('token',result.token); localStorage.setItem('user',JSON.stringify(result.user));
    await openMainScreen();
  } catch(error) { setError('login',describeError(error)); }
  finally { button.disabled=false; }
});

equipmentForm.addEventListener('submit',async event => {
  event.preventDefault(); clearErrors();
  const button=document.getElementById('equipment-button'); button.disabled=true;
  const employee=document.getElementById('equipment-employee').value;
  try {
    await createEquipment({title:document.getElementById('equipment-title').value.trim(),inventory_number:document.getElementById('equipment-inventory').value.trim(),description:document.getElementById('equipment-description').value.trim(),category_id:Number(document.getElementById('equipment-category').value),employee_id:employee === '' ? null : Number(employee),status:'in_use'});
    equipmentForm.reset(); await refreshList();
  } catch(error) {
    let shown=false;
    for (const [field,message] of Object.entries(error.fields || {})) if (ERROR_IDS[field]) { setError(ERROR_IDS[field],message); shown=true; }
    if (!shown) setError('form',describeError(error));
  } finally { button.disabled=false; }
});

document.getElementById('logout-button').addEventListener('click',async()=>{await logout(); localStorage.removeItem('token');localStorage.removeItem('user');equipmentBody.innerHTML='';showScreen('login');});
document.getElementById('refresh-button').addEventListener('click',refreshList);
statusFilter.addEventListener('change',refreshList);
searchInput.addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(refreshList,300);});
(async()=>{if (!getToken()) {showScreen('login');return;} try {const user=await me();localStorage.setItem('user',JSON.stringify(user));await openMainScreen();} catch(error) {showScreen('login');}})();

function renderSearchResults(data) {
  const info = document.getElementById('fts-info');
  const list = document.getElementById('fts-results');
  list.innerHTML = '';
  if (data.total === 0) {
    info.textContent = data.message;
    return;
  }
  info.textContent = 'Найдено: ' + data.total + ' · искал ' + data.took_ms + ' мс · поиск: ' + (data.engine === 'opensearch' ? 'OpenSearch' : 'PostgreSQL (упрощённый режим)');
  for (let i = 0; i < data.results.length; i++) {
    const hit = data.results[i];
    const title = hit.highlight.title || escapeHtml(hit.title);
    const category = hit.highlight.category_title || escapeHtml(hit.category_title);
    const text = hit.highlight.description || escapeHtml(hit.description);
    const item = document.createElement('li');
    item.innerHTML = '<strong>' + title + '</strong> <span class="badge">' + escapeHtml(STATUS_NAMES[hit.status] || hit.status) + '</span>'
      + '<br><small>Категория: ' + category + (text ? ' · ' + text : '') + '</small>';
    list.appendChild(item);
  }
}

async function onSearchSubmit(event) {
  event.preventDefault();
  const text = document.getElementById('fts-input').value.trim();
  const info = document.getElementById('fts-info');
  if (text === '') {
    info.textContent = 'Введите слова для поиска.';
    return;
  }
  info.textContent = 'Ищу…';
  try {
    renderSearchResults(await searchEquipment(text));
  } catch (error) {
    document.getElementById('fts-results').innerHTML = '';
    info.textContent = describeError(error, 'Поиск не удался');
  }
}


document.getElementById('search-form').addEventListener('submit', onSearchSubmit);

function showAiBox(title, text, sources) {
  document.getElementById('ai-title').textContent = title;
  document.getElementById('ai-text').textContent = text;
  const list = document.getElementById('ai-sources');
  list.innerHTML = '';
  for (let i = 0; i < (sources || []).length; i++) {
    const item = document.createElement('li');
    item.textContent = '#' + sources[i].id + ' ' + sources[i].title + (sources[i].cited ? '  (в ответе)' : '');
    list.appendChild(item);
  }
  document.getElementById('ai-box').hidden = false;
}

function describeAiError(error) {
  if (error.status === 429) {
    return 'Слишком много запросов к AI. Подождите минуту.';
  }
  if (error.status === 502) {
    return 'AI-сервис сейчас недоступен или ответил неправильно. Попробуйте позже.';
  }
  return describeError(error, 'Запрос к AI не удался');
}

async function onSummaryClick(event) {
  const button = event.target;
  const id = button.dataset.id;
  button.disabled = true;
  button.textContent = '…';
  try {
    const data = await summarizeEquipment(id);
    showAiBox('Резюме оборудования #' + id + ' · модель: ' + data.model + (data.cached ? ' · из кеша' : ''), data.summary, []);
  } catch (error) {
    showAiBox('Резюме оборудования #' + id, describeAiError(error), []);
  } finally {
    button.disabled = false;
    button.textContent = 'Резюме';
  }
}

async function onAskSubmit(event) {
  event.preventDefault();
  const question = document.getElementById('ai-input').value.trim();
  const info = document.getElementById('ai-info');
  if (question.length < 3) {
    info.textContent = 'Введите вопрос (не короче 3 символов).';
    return;
  }
  const button = document.getElementById('ai-button');
  button.disabled = true;
  info.textContent = 'Думаю…';
  try {
    const data = await askAssistant(question);
    showAiBox('Вопрос: ' + data.question + ' · модель: ' + data.model + (data.cached ? ' · из кеша' : ''), data.answer, data.sources);
    info.textContent = 'Источники (найденное оборудование) перечислены под ответом.';
  } catch (error) {
    info.textContent = describeAiError(error);
  } finally {
    button.disabled = false;
  }
}


document.getElementById('ai-form').addEventListener('submit', onAskSubmit);
