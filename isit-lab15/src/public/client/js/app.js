// app.js — логика страницы.

const loginScreen = document.getElementById('login-screen');
const mainScreen = document.getElementById('main-screen');
const loginForm = document.getElementById('login-form');
const taskForm = document.getElementById('task-form'); // Форма создания брони
const taskBody = document.getElementById('task-body');
const taskTable = document.getElementById('task-table');
const messageBox = document.getElementById('message');
const statusFilter = document.getElementById('status-filter');
const searchInput = document.getElementById('search-input');

const STATUS_NAMES = { new: 'Новая', confirmed: 'Подтверждена', cancelled: 'Отменена' };
const PRIORITY_NAMES = { low: 'Низкий', medium: 'Средний', high: 'Высокий' };
const ROLE_NAMES = { manager: 'Руководитель', user: 'Пользователь' };

const ERROR_IDS = { title: 'title', area_id: 'project', due_date: 'date' }; // 'project' - это id поля в index.html

let areas = [];
let requestCounter = 0;
let searchTimer = null;

function showScreen(name) {
  loginScreen.hidden = (name !== 'login');
  mainScreen.hidden = (name !== 'main');
}

function escapeHtml(text) {
  return String(text)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function formatDate(isoDate) {
  if (!isoDate) {
    return '—';
  }
  const parts = isoDate.split('-');
  return parts[2] + '.' + parts[1] + '.' + parts[0];
}

function areaName(id) {
  for (let i = 0; i < areas.length; i++) {
    if (areas[i].id === id) {
      return areas[i].name;
    }
  }
  return '—';
}

function showMessage(text, isError) {
  messageBox.textContent = text;
  messageBox.className = isError ? 'message error-message' : 'message';
  messageBox.hidden = false;
}

function hideMessage() {
  messageBox.hidden = true;
}

function setError(name, text) {
  document.getElementById('error-' + name).textContent = text;
}

function clearErrors() {
  const errors = document.querySelectorAll('.error');
  for (let i = 0; i < errors.length; i++) {
    errors[i].textContent = '';
  }
}

function describeError(error, action) {
  if (error.status === undefined) {
    return 'Нет связи с сервером. Проверьте подключение и повторите.';
  }
  if (error.status === 403) {
    return 'Недостаточно прав для этого действия.';
  }
  return action + ': ' + error.message;
}

function showFieldErrors(fields) {
  let shown = false;
  for (const name in fields) {
    if (ERROR_IDS[name]) {
      setError(ERROR_IDS[name], fields[name]);
      shown = true;
    }
  }
  return shown;
}

function handleUnauthorized() {
  document.getElementById('ask').reset();
  document.getElementById('answer').textContent = '';
  document.getElementById('summary').textContent = '';
  taskForm.reset();
  localStorage.removeItem('token');
  localStorage.removeItem('user');
  showScreen('login');
  setError('login', 'Сессия истекла. Войдите снова.');
}

function bookingTitle(booking) {
  const match = booking.highlight?.title;
  return typeof match === 'string' ? match.replace(/<(?!\/?mark>)/g, '&lt;') : escapeHtml(booking.title);
}

function renderBookings(bookings) {
  const user = currentUser();
  let html = '';

  for (let i = 0; i < bookings.length; i++) {
    const booking = bookings[i];
    const due = formatDate(booking.due_date);

    let actions = `<button data-ai="summary" data-id="${booking.id}">Резюме</button> <button data-ai="equipment" data-id="${booking.id}">Инвентарь</button> `;
    if (booking.status !== 'confirmed') {
      actions += `<button class="done-button" data-id="${booking.id}">Подтвердить</button> `;
    } else {
      actions += '<span class="done-mark">✓ подтверждено</span> ';
    }
    if (user && user.role === 'manager') {
      actions += `<button class="danger delete-button" data-id="${booking.id}">Удалить</button>`;
    }

    html += `
      <tr>
        <td>${booking.id}</td>
        <td>${bookingTitle(booking)}</td>
        <td>${escapeHtml(areaName(booking.area_id))}</td>
        <td>${STATUS_NAMES[booking.status] || booking.status}</td>
        <td>${PRIORITY_NAMES[booking.priority] || '—'}</td>
        <td>${due}</td>
        <td>${actions}</td>
      </tr>`;
  }

  taskBody.innerHTML = html;
  taskTable.hidden = (bookings.length === 0);

  const doneButtons = document.querySelectorAll('.done-button');
  for (let i = 0; i < doneButtons.length; i++) {
    doneButtons[i].addEventListener('click', onDoneClick);
  }
  const deleteButtons = document.querySelectorAll('.delete-button');
  for (let i = 0; i < deleteButtons.length; i++) {
    deleteButtons[i].addEventListener('click', onDeleteClick);
  }
}

async function loadAreas() {
  areas = await getAreas();
  const select = document.getElementById('task-project'); // Оставляем id 'task-project' для совместимости с html
  let html = '';
  for (let i = 0; i < areas.length; i++) {
    html += `<option value="${areas[i].id}">${escapeHtml(areas[i].name)}</option>`;
  }
  select.innerHTML = html;
}

async function refreshList() {
  const myRequest = ++requestCounter;
  showMessage('Загрузка…', false);

  try {
    const bookings = await getBookings(statusFilter.value, searchInput.value.trim());
    if (myRequest !== requestCounter) {
      return;
    }
    renderBookings(bookings);
    if (bookings.length === 0) {
      showMessage('Брони не найдены. Измените фильтры или создайте новую.', false);
    } else {
      hideMessage();
    }
  } catch (error) {
    if (myRequest !== requestCounter) {
      return;
    }
    renderBookings([]);
    showMessage(describeError(error, 'Не удалось загрузить список'), true);
  }
}

async function onLoginSubmit(event) {
  event.preventDefault();
  clearErrors();

  const email = document.getElementById('login-email').value.trim();
  const password = document.getElementById('login-password').value;

  let hasError = false;
  if (email.indexOf('@') === -1) {
    setError('email', 'Введите корректный email');
    hasError = true;
  }
  if (password.length < 6) {
    setError('password', 'Пароль — не короче 6 символов');
    hasError = true;
  }
  if (hasError) {
    return;
  }

  const button = document.getElementById('login-button');
  button.disabled = true;
  try {
    const result = await login(email, password);
    localStorage.setItem('token', result.token);
    localStorage.setItem('user', JSON.stringify(result.user));
    openMainScreen();
  } catch (error) {
    if (error.status === 401) {
      setError('login', 'Неверный email или пароль');
    } else if (error.status === undefined) {
      setError('login', 'Нет связи с сервером. Попробуйте позже.');
    } else {
      setError('login', error.message);
    }
  } finally {
    button.disabled = false;
  }
}

async function onTaskSubmit(event) {
  event.preventDefault();
  clearErrors();

  const title = document.getElementById('task-title').value.trim();
  const description = document.getElementById('task-description').value.trim();
  const priority = document.getElementById('task-priority').value;
  const dueDate = document.getElementById('task-date').value;
  const areaId = Number(document.getElementById('task-project').value);
  const user = currentUser();

  let hasError = false;
  if (title.length < 3) {
    setError('title', 'Название — не короче 3 символов');
    hasError = true;
  }
  if (hasError) {
    return;
  }

  const button = document.getElementById('task-button');
  button.disabled = true;
  try {
    await createBooking({
      title: title,
      area_id: areaId,
      user_id: user.id, description,
      priority: priority,
      due_date: dueDate === '' ? null : dueDate,
      status: 'new'
    });
    taskForm.reset();
    await refreshList();
  } catch (error) {
    if (error.status === 422) {
      if (!showFieldErrors(error.fields)) {
        setError('form', error.message);
      }
    } else {
      setError('form', describeError(error, 'Не удалось создать бронь'));
    }
  } finally {
    button.disabled = false;
  }
}

async function onDoneClick(event) {
  const id = event.target.dataset.id;
  event.target.disabled = true;
  try {
    await updateBooking(id, { status: 'confirmed' });
    await refreshList();
  } catch (error) {
    showMessage(describeError(error, 'Не удалось изменить бронь'), true);
  }
}

async function onDeleteClick(event) {
  const id = event.target.dataset.id;

  if (!confirm('Удалить бронь №' + id + '?')) {
    return;
  }

  event.target.disabled = true;
  try {
    await deleteBooking(id);
    await refreshList();
  } catch (error) {
    event.target.disabled = false;
    showMessage(describeError(error, 'Не удалось удалить'), true);
  }
}

async function onLogoutClick() {
  await logout();
  document.getElementById('ask').reset();
  document.getElementById('answer').textContent = '';
  document.getElementById('summary').textContent = '';
  taskForm.reset();
  localStorage.removeItem('token');
  localStorage.removeItem('user');
  taskBody.innerHTML = '';
  areas = [];
  clearErrors();
  document.getElementById('login-password').value = '';
  showScreen('login');
}

function onSearchInput() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(refreshList, 300);
}

loginForm.addEventListener('submit', onLoginSubmit);
taskForm.addEventListener('submit', onTaskSubmit);
statusFilter.addEventListener('change', refreshList);
searchInput.addEventListener('input', onSearchInput);
document.getElementById('refresh-button').addEventListener('click', refreshList);
document.getElementById('logout-button').addEventListener('click', onLogoutClick);

async function openMainScreen() {
  const user = currentUser();
  document.getElementById('user-name').textContent = user.name;
  document.getElementById('user-role').textContent = ROLE_NAMES[user.role] || user.role;
  showScreen('main');

  try {
    await loadAreas();
  } catch (error) {
    showMessage(describeError(error, 'Не удалось загрузить площадки'), true);
  }
  await refreshList();
}

async function start() {
  if (!getToken()) {
    showScreen('login');
    return;
  }
  try {
    const user = await me();
    localStorage.setItem('user', JSON.stringify(user));
    openMainScreen();
  } catch (error) {
    showScreen('login');
    if (error.status === undefined) {
      setError('login', 'Нет связи с сервером. Попробуйте позже.');
    }
  }
}

start();
