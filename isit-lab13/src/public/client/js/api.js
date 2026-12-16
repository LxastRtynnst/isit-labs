// api.js — все обращения к серверу собраны в этом файле.

function getToken() {
  return localStorage.getItem('token');
}

function currentUser() {
  try {
    return JSON.parse(localStorage.getItem('user'));
  } catch (error) {
    return null;
  }
}

function authHeaders() {
  return {
    'Content-Type': 'application/json',
    'Authorization': 'Bearer ' + getToken()
  };
}

async function checkResponse(response, isLogin) {
  if (response.ok) {
    return;
  }

  let data = {};
  try {
    data = await response.json();
  } catch (error) {
  }

  const error = new Error(data.error || 'Ошибка сервера: ' + response.status);
  error.status = response.status;
  error.fields = data.errors || {};

  if (response.status === 401 && !isLogin) {
    handleUnauthorized();
  }

  throw error;
}

async function login(email, password) {
  const response = await fetch(API_BASE + '/api/auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: email, password: password })
  });
  await checkResponse(response, true);
  return await response.json();
}

async function me() {
  const response = await fetch(API_BASE + '/api/auth/me', { headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

async function logout() {
  try {
    await fetch(API_BASE + '/api/auth/logout', { method: 'POST', headers: authHeaders() });
  } catch (error) {
  }
}

async function getAreas() {
  const response = await fetch(API_BASE + '/api/areas', { headers: authHeaders() });
  await checkResponse(response);
  return await response.json();
}

async function getBookings(status, text) {
  const searching = text !== '';
  let url = API_BASE + (searching ? '/api/search?limit=100' : '/api/bookings?sort=-id');
  if (status !== '') {
    url = url + '&status=' + encodeURIComponent(status);
  }
  if (text !== '') {
    url = url + '&q=' + encodeURIComponent(text);
  }

  const response = await fetch(url, { headers: authHeaders() });
  await checkResponse(response);
  const data = await response.json();
  return searching ? data.results : data;
}

async function createBooking(booking) {
  const response = await fetch(API_BASE + '/api/bookings', {
    method: 'POST',
    headers: authHeaders(),
    body: JSON.stringify(booking)
  });
  await checkResponse(response);
  return await response.json();
}

async function updateBooking(id, changes) {
  const response = await fetch(API_BASE + '/api/bookings/' + id, {
    method: 'PATCH',
    headers: authHeaders(),
    body: JSON.stringify(changes)
  });
  await checkResponse(response);
  return await response.json();
}

async function deleteBooking(id) {
  const response = await fetch(API_BASE + '/api/bookings/' + id, {
    method: 'DELETE',
    headers: authHeaders()
  });
  await checkResponse(response);
}
