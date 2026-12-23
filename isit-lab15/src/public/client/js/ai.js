async function requestAI(path, data, target, render) {
  const session = getToken();
  target.textContent = 'Обработка…';
  try {
    const response = await fetch(API_BASE + '/api/' + path, {
      method: 'POST', headers: authHeaders(), body: JSON.stringify(data)
    });
    await checkResponse(response);
    const result = await response.json();
    if (getToken() !== session) return;
    target.textContent = render(result) + (result.cached ? ' · из кеша' : '');
  } catch (error) {
    target.textContent = error.message;
  }
}

document.querySelector('#ask').onsubmit = event => {
  event.preventDefault();
  const question = event.target.querySelector('input').value;
  requestAI('ai/ask', {question}, document.querySelector('#answer'), r => r.answer);
};

document.addEventListener('click', event => {
  const {ai, id} = event.target.dataset;
  if (!ai) return;
  const output = document.querySelector('#summary');
  if (ai === 'describe') {
    const title = document.querySelector('#task-title').value;
    requestAI('ai/describe', {title}, output, r => {
      document.querySelector('#task-description').value = r.description;
      return 'Черновик описания добавлен в форму.';
    });
  } else {
    requestAI('bookings/' + id + '/ai/' + ai, {}, output,
      r => r.summary || 'Инвентарь для брони №' + id + ' — ' + r.items.join(', '));
  }
});
