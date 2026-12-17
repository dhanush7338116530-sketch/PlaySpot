const PS_BALLS = ['⚽', '🏀', '🏏', '🎾', '🏐'];
let ballIdx = 0;

function ensureOverlays() {
  if (!document.getElementById('ps-loader')) {
    const loader = document.createElement('div');
    loader.id = 'ps-loader';
    loader.innerHTML = `
      <div class="loader-track"><div class="rolling-ball" id="ps-ball">⚽</div></div>
      <div class="loader-text" id="ps-loader-text">Loading PlaySpot...</div>
    `;
    document.body.appendChild(loader);
  }
  if (!document.getElementById('ps-toast')) {
    const toast = document.createElement('div');
    toast.id = 'ps-toast';
    document.body.appendChild(toast);
  }
}

function showLoader(text = 'Loading PlaySpot...') {
  ensureOverlays();
  document.getElementById('ps-ball').textContent = PS_BALLS[ballIdx % PS_BALLS.length];
  ballIdx++;
  document.getElementById('ps-loader-text').textContent = text;
  document.getElementById('ps-loader').classList.add('active');
}

function hideLoader() {
  const el = document.getElementById('ps-loader');
  if (el) el.classList.remove('active');
}

function goToPage(url, text = 'Switching field...') {
  showLoader(text);
  setTimeout(() => { window.location.href = url; }, 450);
}

let toastTimer;
function showToast(msg, isError = false, duration = 4500) {
  ensureOverlays();
  const el = document.getElementById('ps-toast');
  el.textContent = msg;
  el.classList.toggle('error', isError);
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), duration);
}

async function apiFetch(url, options = {}, loaderText = 'Please wait...') {
  showLoader(loaderText);
  try {
    const res = await fetch(url, options);
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Request failed');
    return data;
  } finally {
    hideLoader();
  }
}

function requestUserLocation() {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve(null);
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 8000 }
    );
  });
}

document.addEventListener('DOMContentLoaded', ensureOverlays);