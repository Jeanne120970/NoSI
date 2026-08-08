// ============================================================
// NoSIM · script.js
// Este archivo YA NO simula nada en el navegador: habla de verdad
// con el backend PHP (MongoDB) vía fetch(). Dos personas en dos
// computadoras distintas pueden verse y escribirse siempre que
// ambas apunten al mismo backend (mismo XAMPP/servidor).
// Cargado como <script type="module" src="js/script.js"> en index.html
// ============================================================

import { initializeApp } from "https://www.gstatic.com/firebasejs/10.8.0/firebase-app.js";
import {
  getAuth,
  GoogleAuthProvider,
  signInWithPopup
} from "https://www.gstatic.com/firebasejs/10.8.0/firebase-auth.js";

// ------------------------------------------------------------
// 1. Configuración de Firebase (del proyecto "nosim-84763")
// ------------------------------------------------------------
const firebaseConfig = {
  apiKey: "AIzaSyCIJ5haEpO0PRAMoMP3doAg3qXz60SdnWs",
  authDomain: "nosim-84763.firebaseapp.com",
  projectId: "nosim-84763",
  storageBucket: "nosim-84763.firebasestorage.app",
  messagingSenderId: "718187486417",
  appId: "1:718187486417:web:0c5b9d1d1e8bcfa3aa79f0"
};
const firebaseApp = initializeApp(firebaseConfig);
const firebaseAuth = getAuth(firebaseApp);
const googleProvider = new GoogleAuthProvider();

// ------------------------------------------------------------
// 2. Configuración de la API y estado de sesión
// ------------------------------------------------------------
// Ruta relativa a donde vive este index.html. Si tu proyecto está en
// http://localhost/nosim-webservices/index.html, esto apunta a
// http://localhost/nosim-webservices/public/api/...
const API_BASE = 'backend/public';

const AVATAR_COLORS = ['#7F77DD','#1D9E75','#D85A30','#D4537E','#378ADD','#639922','#EF9F27','#534AB7'];

let currentUser = null;      // { id, nombre, email }
let accessToken = null;
let refreshToken = null;
let activeChatWith = null;   // { id, nombre, email }
let authTab = 'login';
let captchaOk = false;
let conversaciones = [];               // última lista traída del servidor
let mapaConversacionPorContacto = {};  // contactoId -> conversacionId

function guardarSesionLocal(){
  try {
    localStorage.setItem('nosim_access_token', accessToken || '');
    localStorage.setItem('nosim_refresh_token', refreshToken || '');
    localStorage.setItem('nosim_user', JSON.stringify(currentUser || null));
  } catch(e) {}
}
function borrarSesionLocal(){
  try {
    localStorage.removeItem('nosim_access_token');
    localStorage.removeItem('nosim_refresh_token');
    localStorage.removeItem('nosim_user');
  } catch(e) {}
}

// ------------------------------------------------------------
// 3. Cliente HTTP hacia el backend (con reintento de refresh token)
// ------------------------------------------------------------
async function apiFetch(path, { method = 'GET', body = null, isForm = false, auth = true } = {}, _retried = false){
  const headers = {};
  if (!isForm) headers['Content-Type'] = 'application/json';
  if (auth && accessToken) headers['Authorization'] = 'Bearer ' + accessToken;

  const resp = await fetch(API_BASE + path, {
    method,
    headers,
    body: isForm ? body : (body !== null ? JSON.stringify(body) : undefined)
  });

  let data = null;
  try { data = await resp.json(); } catch(e) {}

  if (!resp.ok){
    if (resp.status === 401 && auth && !_retried && refreshToken){
      const renovado = await intentarRefrescarToken();
      if (renovado) return apiFetch(path, { method, body, isForm, auth }, true);
    }
    if (resp.status === 401 && auth){
      secLog('block','AUTH','Sesión inválida o expirada, cerrando sesión local');
      cerrarSesionUI();
    }
    const err = new Error((data && data.error) || ('Error ' + resp.status));
    err.status = resp.status;
    throw err;
  }
  return data;
}

async function intentarRefrescarToken(){
  try {
    const resp = await fetch(API_BASE + '/api/auth/refrescar', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refreshToken })
    });
    const data = await resp.json();
    if (resp.ok && data.accessToken){
      accessToken = data.accessToken;
      guardarSesionLocal();
      secLog('ok','JWT','Access token renovado automáticamente');
      return true;
    }
  } catch(e) {}
  return false;
}

// ------------------------------------------------------------
// 4. Utilidades de UI (avatares, sanitización visual, logs)
// ------------------------------------------------------------
function colorFor(id){
  let hash = 0;
  for (let i=0;i<id.length;i++) hash = id.charCodeAt(i) + ((hash<<5)-hash);
  return AVATAR_COLORS[Math.abs(hash) % AVATAR_COLORS.length];
}
function initials(nombre){
  const parts = (nombre||'').trim().split(/\s+/);
  return ((parts[0]?.[0]||'') + (parts[1]?.[0]||'')).toUpperCase();
}
function horaCorta(fecha){
  const d = fecha ? new Date(fecha) : new Date();
  return d.toLocaleTimeString('es-MX',{hour:'2-digit',minute:'2-digit'});
}
function escaparHTML(texto){
  const div = document.createElement('div');
  div.textContent = texto || '';
  return div.innerHTML;
}

function secLog(tipo, tag, mensaje){
  const cont = document.getElementById('secLog');
  if (!cont) return;
  const div = document.createElement('div');
  div.className = 'sec-entry ' + tipo;
  div.innerHTML = '<span class="time">'+new Date().toLocaleTimeString('es-MX',{hour12:false})+'</span> <b>'+tag+'</b> '+mensaje;
  cont.appendChild(div);
  cont.scrollTop = cont.scrollHeight;
}

// ------------------------------------------------------------
// 5. Captcha (Google reCAPTCHA v2 checkbox)
// ------------------------------------------------------------
window.onCaptchaOk = function(){
  captchaOk = true;
  document.getElementById('authSubmit').disabled = false;
  secLog('ok','CAPTCHA','Verificación humana superada, formulario habilitado');
};
window.onCaptchaExpired = function(){
  captchaOk = false;
  document.getElementById('authSubmit').disabled = true;
  secLog('warn','CAPTCHA','El desafío expiró, vuelve a marcarlo');
};
function reiniciarCaptcha(){
  captchaOk = false;
  document.getElementById('authSubmit').disabled = true;
  if (window.grecaptcha) grecaptcha.reset();
}

// ------------------------------------------------------------
// 6. Pestañas login/registro
// ------------------------------------------------------------
document.getElementById('tabLogin').onclick = () => setAuthTab('login');
document.getElementById('tabReg').onclick = () => setAuthTab('reg');
function setAuthTab(tab){
  authTab = tab;
  document.getElementById('tabLogin').classList.toggle('active', tab==='login');
  document.getElementById('tabReg').classList.toggle('active', tab==='reg');
  document.getElementById('regNombre').style.display = tab==='reg' ? 'block' : 'none';
  document.getElementById('authSubmit').textContent = tab==='reg' ? 'Crear cuenta' : 'Entrar';
  document.getElementById('authErr').textContent = '';
}

// ------------------------------------------------------------
// 7. Login / registro con correo y contraseña (contra el backend real)
// ------------------------------------------------------------
document.getElementById('authSubmit').onclick = async () => {
  const errEl = document.getElementById('authErr');
  errEl.textContent = '';

  if (!captchaOk){ errEl.textContent = 'Confirma el captcha antes de continuar.'; return; }
  const captchaToken = window.grecaptcha ? grecaptcha.getResponse() : '';

  const email = document.getElementById('authEmail').value.trim().toLowerCase();
  const pass = document.getElementById('authPass').value;
  const nombre = document.getElementById('regNombre').value.trim();

  if (!email || !pass){ errEl.textContent = 'Correo y contraseña son obligatorios.'; return; }
  if (authTab === 'reg' && !nombre){ errEl.textContent = 'El nombre es obligatorio.'; return; }

  const boton = document.getElementById('authSubmit');
  boton.disabled = true;

  try {
    const ruta = authTab === 'reg' ? '/api/auth/registro' : '/api/auth/login';
    const cuerpo = authTab === 'reg'
      ? { nombre, email, password: pass, captchaToken }
      : { email, password: pass, captchaToken };

    secLog('ok', authTab==='reg' ? 'REGISTRO' : 'LOGIN', 'Enviando credenciales al backend ('+ruta+')…');
    const data = await apiFetch(ruta, { method: 'POST', body: cuerpo, auth: false });

    accessToken = data.accessToken;
    refreshToken = data.refreshToken;
    currentUser = data.usuario || { id: data.usuarioId, nombre, email };
    guardarSesionLocal();
    secLog('ok','JWT','Token emitido por el servidor para <b>'+currentUser.email+'</b>');

    await entrarAlChat();
  } catch(e){
    secLog('block', authTab==='reg' ? 'REGISTRO' : 'LOGIN', 'Rechazado por el backend: '+e.message);
    errEl.textContent = e.message || 'Ocurrió un error, intenta de nuevo.';
    reiniciarCaptcha();
  } finally {
    boton.disabled = false;
  }
};

// ------------------------------------------------------------
// 8. Continuar con Google (Firebase Auth real + verificación en el backend)
// ------------------------------------------------------------
document.getElementById('googleBtn').onclick = async () => {
  const errEl = document.getElementById('authErr');
  errEl.textContent = '';

  try {
    const resultado = await signInWithPopup(firebaseAuth, googleProvider);
    const usuarioGoogle = resultado.user;
    const idToken = await usuarioGoogle.getIdToken();

    secLog('ok','FIREBASE','Google verificó la identidad de '+usuarioGoogle.email+', validando con el backend…');

    const data = await apiFetch('/api/auth/google', { method: 'POST', body: { idToken }, auth: false });

    accessToken = data.accessToken;
    refreshToken = data.refreshToken;
    currentUser = data.usuario;
    guardarSesionLocal();
    secLog('ok','JWT','Sesión de NoSIM creada para '+currentUser.email+' vía Google');

    await entrarAlChat();
  } catch (e) {
    secLog('block','FIREBASE/AUTH','Error en Google Sign-In: '+(e.code || e.message));
    errEl.textContent = 'No se pudo iniciar sesión con Google.';
  }
};

// ------------------------------------------------------------
// 9. Sesión activa / restaurar / cerrar sesión
// ------------------------------------------------------------
async function entrarAlChat(){
  document.getElementById('authScreen').style.display = 'none';
  document.getElementById('appShell').classList.add('active');
  document.getElementById('myAvatar').style.background = colorFor(currentUser.id);
  document.getElementById('myAvatar').textContent = initials(currentUser.nombre);
  document.getElementById('myName').textContent = currentUser.nombre;

  activeChatWith = null;
  document.getElementById('chatActive').style.display = 'none';
  document.getElementById('chatPlaceholder').style.display = 'flex';

  await cargarConversaciones();
  iniciarSondeo();
}

function cerrarSesionUI(){
  currentUser = null; accessToken = null; refreshToken = null; activeChatWith = null;
  conversaciones = []; mapaConversacionPorContacto = {};
  borrarSesionLocal();
  detenerSondeo();
  document.getElementById('appShell').classList.remove('active');
  document.getElementById('authScreen').style.display = 'flex';
  document.getElementById('authEmail').value = '';
  document.getElementById('authPass').value = '';
  document.getElementById('regNombre').value = '';
  document.getElementById('secDrawer').classList.remove('open');
  reiniciarCaptcha();
}

document.getElementById('logoutBtn').onclick = () => {
  secLog('ok','SESIÓN','Cerrando sesión para <b>'+(currentUser?currentUser.email:'')+'</b>');
  cerrarSesionUI();
};

document.getElementById('shieldBtn').onclick = () => document.getElementById('secDrawer').classList.add('open');
document.getElementById('secClose').onclick = () => document.getElementById('secDrawer').classList.remove('open');

async function restaurarSesion(){
  try {
    const token = localStorage.getItem('nosim_access_token');
    const refresh = localStorage.getItem('nosim_refresh_token');
    const usuarioGuardado = localStorage.getItem('nosim_user');
    if (!token || !usuarioGuardado) return;

    accessToken = token;
    refreshToken = refresh;
    currentUser = JSON.parse(usuarioGuardado);

    secLog('ok','SESIÓN','Sesión previa encontrada, verificando con el servidor…');
    await cargarConversacionesSilencioso(); // valida el token contra el backend
    await entrarAlChat();
  } catch(e){
    secLog('warn','SESIÓN','No se pudo restaurar la sesión previa: '+e.message);
    borrarSesionLocal();
  }
}

// ------------------------------------------------------------
// 10. Buscador de usuarios (contra el backend)
// ------------------------------------------------------------
const searchInput = document.getElementById('searchInput');
const searchResults = document.getElementById('searchResults');
let searchDebounce = null;

searchInput.addEventListener('input', () => {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(renderSearch, 250);
});
searchInput.addEventListener('focus', renderSearch);
document.addEventListener('click', (e) => {
  if (!e.target.closest('.search-wrap')) searchResults.style.display = 'none';
});

async function renderSearch(){
  const q = searchInput.value.trim();
  if (q.length < 2){ searchResults.style.display = 'none'; return; }

  let resultados = [];
  try {
    const data = await apiFetch('/api/usuarios/buscar?q=' + encodeURIComponent(q));
    resultados = data.usuarios || [];
  } catch(e){
    secLog('block','BÚSQUEDA','Error consultando usuarios: '+e.message);
  }

  searchResults.innerHTML = '';
  if (resultados.length === 0){
    searchResults.innerHTML = '<div class="search-empty">Ningún usuario coincide con "'+escaparHTML(q)+'".<br>Pídele que cree su cuenta en NoSIM y vuelve a buscar.</div>';
  } else {
    resultados.forEach(u => {
      const row = document.createElement('div');
      row.className = 'profile-row';
      row.innerHTML = '<div class="avatar" style="background:'+colorFor(u.id)+'">'+initials(u.nombre)+'</div>'+
        '<div class="row-main"><div class="row-name">'+escaparHTML(u.nombre)+'</div>'+
        '<div class="row-preview">'+escaparHTML(u.email)+'</div></div>'+
        '<div class="profile-cta">'+
          '<svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>'+
          '<span>Enviar mensaje</span>'+
        '</div>';
      row.onclick = () => { openChat(u); searchInput.value=''; searchResults.style.display='none'; };
      searchResults.appendChild(row);
    });
  }
  searchResults.style.display = 'block';
}

// ------------------------------------------------------------
// 11. Lista de conversaciones (sidebar)
// ------------------------------------------------------------
async function cargarConversaciones(){
  try {
    await cargarConversacionesSilencioso();
  } catch(e){
    secLog('block','CONVERSACIONES','No se pudo cargar la lista: '+e.message);
  }
  renderChatList();
}
async function cargarConversacionesSilencioso(){
  const data = await apiFetch('/api/conversaciones');
  conversaciones = data.conversaciones || [];
  mapaConversacionPorContacto = {};
  conversaciones.forEach(c => { mapaConversacionPorContacto[c.contacto.id] = c.conversacionId; });
}

function renderChatList(){
  const cont = document.getElementById('chatList');
  cont.innerHTML = '';

  if (conversaciones.length === 0){
    cont.innerHTML = '<div class="empty-list">Aún no tienes conversaciones.<br>Usa el buscador de arriba para encontrar a alguien y escribirle.</div>';
    return;
  }

  conversaciones.forEach(c => {
    const u = c.contacto;
    const row = document.createElement('div');
    row.className = 'row' + (activeChatWith && activeChatWith.id===u.id ? ' active' : '');
    row.innerHTML = '<div class="avatar sm" style="background:'+colorFor(u.id)+'">'+initials(u.nombre)+'</div>'+
      '<div class="row-main">'+
        '<div class="row-top"><div class="row-name">'+escaparHTML(u.nombre)+'</div>'+
          '<div class="row-time">'+(c.ultimaActividad ? horaCorta(c.ultimaActividad.$date || c.ultimaActividad) : '')+'</div></div>'+
        '<div class="row-bottom"><div class="row-preview">'+escaparHTML(c.ultimoMensaje || '')+'</div>'+
          (c.noLeidos>0 ? '<div class="row-badge">'+c.noLeidos+'</div>' : '')+
        '</div>'+
      '</div>';
    row.onclick = () => openChat(u);
    cont.appendChild(row);
  });
}

// ------------------------------------------------------------
// 12. Chat activo
// ------------------------------------------------------------
async function openChat(usuario){
  activeChatWith = usuario;
  document.getElementById('chatPlaceholder').style.display = 'none';
  document.getElementById('chatActive').style.display = 'flex';
  document.getElementById('chatAvatar').style.background = colorFor(usuario.id);
  document.getElementById('chatAvatar').textContent = initials(usuario.nombre);
  document.getElementById('chatName').textContent = usuario.nombre;
  document.getElementById('chatStatus').textContent = usuario.email;

  document.getElementById('chatMessages').innerHTML = '';
  await cargarHistorial(usuario.id, { silencioso: false });
  renderChatList();
}

async function cargarHistorial(contactoId, { silencioso } = { silencioso: true }){
  const conversacionId = mapaConversacionPorContacto[contactoId];
  if (!conversacionId) return; // aún no existe conversación (nadie ha escrito primero)

  try {
    const data = await apiFetch('/api/conversaciones/' + conversacionId);
    if (activeChatWith && activeChatWith.id === contactoId){
      renderMessages(data.mensajes || []);
    }
  } catch(e){
    if (!silencioso) secLog('block','HISTORIAL','No se pudo cargar la conversación: '+e.message);
  }
}

function renderMessages(mensajes){
  const cont = document.getElementById('chatMessages');
  cont.innerHTML = '';

  const daySep = document.createElement('div');
  daySep.className = 'day-sep';
  daySep.textContent = 'Hoy';
  cont.appendChild(daySep);

  mensajes.forEach(m => {
    const mine = m.remitenteId === currentUser.id;
    const row = document.createElement('div');
    row.className = 'msg-row ' + (mine ? 'mine' : 'theirs');
    const bubble = document.createElement('div');
    bubble.className = 'bubble ' + (mine ? 'mine' : 'theirs');
    let html = escaparHTML(m.texto);
    if (m.archivoUrl){
      html += (html?'<br>':'') + '<img src="'+m.archivoUrl+'" alt="adjunto">';
    }
    html += '<div class="meta"><span class="time">'+horaCorta(m.enviadoEn && (m.enviadoEn.$date || m.enviadoEn))+'</span>';
    if (mine){
      html += '<span class="ticks '+(m.leido?'tick-read':'tick-sent')+'">'+
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'+
        '</span>';
    }
    html += '</div>';
    bubble.innerHTML = html;
    row.appendChild(bubble);
    cont.appendChild(row);
  });
  cont.scrollTop = cont.scrollHeight;
}

// ------------------------------------------------------------
// 13. Enviar mensajes / adjuntar archivos
// ------------------------------------------------------------
document.getElementById('sendBtn').onclick = () => sendMessage();
document.getElementById('msgInput').addEventListener('keydown', e => { if (e.key === 'Enter') sendMessage(); });
document.getElementById('fileInput').addEventListener('change', adjuntarArchivo);

async function sendMessage(archivo){
  const input = document.getElementById('msgInput');
  const texto = input.value.trim();
  if (!texto && !archivo) return;
  if (!activeChatWith) return;

  try {
    let data;
    if (archivo){
      const form = new FormData();
      form.append('destinatarioId', activeChatWith.id);
      form.append('texto', texto);
      form.append('archivo', archivo);
      secLog('ok','CLOUDINARY','Subiendo archivo al backend…');
      data = await apiFetch('/api/mensajes/enviar', { method: 'POST', body: form, isForm: true });
    } else {
      data = await apiFetch('/api/mensajes/enviar', { method: 'POST', body: { destinatarioId: activeChatWith.id, texto } });
    }

    input.value = '';
    mapaConversacionPorContacto[activeChatWith.id] = data.conversacionId;
    secLog('ok','MENSAJE','Guardado en MongoDB y entregado a '+activeChatWith.email);

    await cargarHistorial(activeChatWith.id);
    await cargarConversaciones();
  } catch(e){
    secLog('block','MENSAJE','No se pudo enviar: '+e.message);
  }
}

function adjuntarArchivo(event){
  const file = event.target.files[0];
  if (!file || !activeChatWith) return;
  sendMessage(file);
  event.target.value = '';
}

// ------------------------------------------------------------
// 14. Sondeo periódico (pseudo tiempo real sin WebSockets)
// ------------------------------------------------------------
let intervaloSondeo = null;
function iniciarSondeo(){
  detenerSondeo();
  intervaloSondeo = setInterval(async () => {
    if (!currentUser) return;
    await cargarConversaciones();
    if (activeChatWith) await cargarHistorial(activeChatWith.id);
  }, 4000);
}
function detenerSondeo(){
  if (intervaloSondeo){ clearInterval(intervaloSondeo); intervaloSondeo = null; }
}
window.addEventListener('focus', () => {
  if (currentUser){ cargarConversaciones(); if (activeChatWith) cargarHistorial(activeChatWith.id); }
});

// ------------------------------------------------------------
// 15. Arranque
// ------------------------------------------------------------
secLog('ok','SISTEMA','Consola lista. Verificando sesión con el servidor…');
restaurarSesion();
