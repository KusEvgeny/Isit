// api.js — все обращения к серверу собраны в этом файле.

// ---------- Токен и вошедший участник ----------
// После входа сервер выдаёт токен — «пропуск». Он хранится в браузере (localStorage) и
// отправляется с каждым запросом в заголовке Authorization. Вместе с ним сохраняем данные участника (имя, роль).

function getToken() {
  return localStorage.getItem('token');
}

// Вошедший участник: { id, name, email, role } или null
function currentUser() {
  try {
    return JSON.parse(localStorage.getItem('user'));
  } catch (error) {
    return null;
  }
}

// Заголовки, которые нужно отправлять с каждым запросом
function authHeaders() {
  return {
    'Content-Type': 'application/json',
    'Authorization': 'Bearer ' + getToken()
  };
}

// ---------- Проверка ответа сервера ----------
// Функция fetch не считает ошибками коды 401, 404, 422, 500: она «ругается» только когда нет связи.
// Поэтому response.ok проверяем сами и превращаем ошибку в исключение с понятными полями:
//   error.message — текст от сервера, error.status — код ответа (у ошибок сети его нет),

async function checkResponse(response, isLogin) {
  if (response.ok) {
    return;
  }

  let data = {};
  try {
    data = await response.json();
  } catch (error) {
    // у ответа может не быть тела (или оно не JSON): тогда останутся значения по умолчанию
  }

  const error = new Error(data.error || 'Ошибка сервера: ' + response.status);
  error.status = response.status;
  error.fields = data.errors || {};          // сервер присылает объект { поле: сообщение }

  if (response.status === 401 && !isLogin) {  // токен недействителен: срок вышел или токен отозван
    handleUnauthorized();                     // эта функция написана в app.js
  }

  throw error;
}

// ---------- Вход и выход ----------

// POST /api/auth/login — отправляем email и пароль, получаем { token, expires_at, user }
async function login(email, password) {
  const response = await fetch(API_BASE + '/api/auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: email, password: password })
  });
  await checkResponse(response, true);      // true: для входа ответ 401 означает «неверный пароль», а не «сессия истекла»
  return await response.json();
}

// GET /api/auth/me — кто вошёл по этому токену (заодно проверяет, что токен ещё действует)
async function me() {
  const response = await fetch(API_BASE + '/api/auth/me', { headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

// POST /api/auth/logout — сообщаем серверу, что токен больше не нужен
async function logout() {
  try {
    await fetch(API_BASE + '/api/auth/logout', { method: 'POST', headers: authHeaders() });
  } catch (error) {
    // сервер недоступен: всё равно выходим, токен удалится из браузера
  }
}

async function getCategories() {
  const response = await fetch(API_BASE + '/api/categories', { headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

async function getEquipment(status, text) {
  let url = API_BASE + '/api/equipment?sort=-id';
  if (status !== '') {
    url = url + '&status=' + encodeURIComponent(status);
  }
  if (text !== '') {
    url = url + '&q=' + encodeURIComponent(text);          // encodeURIComponent: знаки & # + и пробелы иначе ломают адрес
  }

  const response = await fetch(url, { headers: authHeaders() });   // 1. отправили запрос и ждём ответ
  await checkResponse(response);                                   // 2. проверили, что нет ошибки
  return await response.json();
}

async function createEquipment(equipment) {
  const response = await fetch(API_BASE + '/api/equipment', {
    method: 'POST',
    headers: authHeaders(),
    body: JSON.stringify(equipment)       // объект -> строка JSON
  });
  await checkResponse(response);
  return await response.json();
}

async function updateEquipment(id, changes) {
  const response = await fetch(API_BASE + '/api/equipment/' + id, {
    method: 'PATCH',
    headers: authHeaders(),
    body: JSON.stringify(changes)
  });
  await checkResponse(response);
  return await response.json();
}

async function deleteEquipment(id) {
  const response = await fetch(API_BASE + '/api/equipment/' + id, {
    method: 'DELETE',
    headers: authHeaders()
  });
  await checkResponse(response);
}

async function getEmployees() {
  const response = await fetch(API_BASE + '/api/employees', {headers: authHeaders()});
  await checkResponse(response);
  return await response.json();
}

async function searchEquipment(text) {
  const response = await fetch(API_BASE + '/api/search?limit=10&q=' + encodeURIComponent(text), { headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

async function summarizeEquipment(id) {
  const response = await fetch(API_BASE + '/api/equipment/' + id + '/ai/summary', { method: 'POST', headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

async function askAssistant(question) {
  const response = await fetch(API_BASE + '/api/ai/ask', { method: 'POST', headers: authHeaders(), body: JSON.stringify({ question: question }) });
  await checkResponse(response);
  return await response.json();
}

