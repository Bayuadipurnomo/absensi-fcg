<!doctype html>
<html>
<head>
  <title>Face Attendance - face-api.js</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
  <style>
    #video { width:100%; max-width:420px; }
    #captured { display:none; max-width:420px; margin-top:10px; }
    .loading { display:none; }
  </style>
</head>
<body class="p-4">
  <h3 class="mb-3">Face Attendance (face-api.js + Geofence)</h3>

  <div class="alert alert-info loading">Loading models...</div>
  <div id="message"></div>

  <div class="row">
    <div class="col-md-6">
      <h5>Register Wajah</h5>
      <form id="register-form">
        <div class="mb-2">
          <label class="form-label">User ID</label>
          <input type="number" id="reg-user-id" class="form-control" required>
        </div>
        <div class="mb-2">
          <label class="form-label">Nama/Label</label>
          <input type="text" id="reg-label" class="form-control" placeholder="Nama user">
        </div>
        <div class="mb-2">
          <label class="form-label">Foto wajah</label>
          <input type="file" id="reg-photo" class="form-control" accept="image/*" required>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Wajah</button>
      </form>
      <img id="reg-preview" style="display:none; max-width:300px; margin-top:10px;" class="img-thumbnail"/>
    </div>

    <div class="col-md-6">
      <h5>Absensi (Kamera + Lokasi)</h5>
      <video id="video" autoplay muted playsinline></video>
      <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-warning" id="snap-btn">Capture & Absen</button>
      </div>
      <canvas id="canvas" style="display:none;"></canvas>
      <img id="captured" class="img-thumbnail"/>
    </div>
  </div>

<script>
let modelsLoaded = false;
let faceMatcher = null;
let currentLat = null, currentLng = null;

const video = document.getElementById('video');
const canvas = document.getElementById('canvas');
const captured = document.getElementById('captured');
const messageEl = document.getElementById('message');

// Load models face-api.js
async function loadModels() {
  document.querySelector('.loading').style.display = 'block';
  try {
    await faceapi.nets.tinyFaceDetector.loadFromUri('/models');
    await faceapi.nets.faceLandmark68Net.loadFromUri('/models');
    await faceapi.nets.faceRecognitionNet.loadFromUri('/models');
    modelsLoaded = true;
    document.querySelector('.loading').style.display = 'none';
    showMessage('Models loaded successfully!', 'success');
    await loadFaceMatcher();
  } catch(e) {
    document.querySelector('.loading').style.display = 'none';
    showMessage('Error loading models: ' + e.message, 'danger');
  }
}

// Load semua embedding dari backend untuk FaceMatcher
async function loadFaceMatcher() {
  try {
    const res = await fetch('/api/embeddings');
    const embeddings = await res.json();
    
    if (embeddings.length === 0) {
      showMessage('Belum ada wajah yang terdaftar.', 'warning');
      return;
    }

    const labeledDescriptors = embeddings.map(emb => {
      return new faceapi.LabeledFaceDescriptors(
        String(emb.user_id),
        [new Float32Array(emb.descriptor)]
      );
    });

    faceMatcher = new faceapi.FaceMatcher(labeledDescriptors, 0.5); // threshold 0.5
    showMessage(${embeddings.length} wajah terdaftar., 'info');
  } catch(e) {
    showMessage('Error loading embeddings: ' + e.message, 'danger');
  }
}

// Init kamera
async function initCam() {
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "user" } });
    video.srcObject = stream;
  } catch(e) {
    showMessage('Izin kamera diperlukan.', 'danger');
  }
}

// Init geolocation
function initGeo() {
  if (!navigator.geolocation) {
    showMessage('Geolocation tidak didukung.', 'danger');
    return;
  }
  navigator.geolocation.getCurrentPosition((pos) => {
    currentLat = pos.coords.latitude;
    currentLng = pos.coords.longitude;
  }, () => {
    showMessage('Aktifkan lokasi untuk absen.', 'warning');
  }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
}

// Register wajah
document.getElementById('register-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  if (!modelsLoaded) return showMessage('Models belum dimuat.', 'danger');

  const userId = document.getElementById('reg-user-id').value;
  const label = document.getElementById('reg-label').value || 'User ' + userId;
  const file = document.getElementById('reg-photo').files[0];

  if (!file) return showMessage('Pilih foto terlebih dahulu.', 'danger');

  const img = await faceapi.bufferToImage(file);
  document.getElementById('reg-preview').src = img.src;
  document.getElementById('reg-preview').style.display = 'block';

  showMessage('Mendeteksi wajah...', 'info');

  const detection = await faceapi
    .detectSingleFace(img, new faceapi.TinyFaceDetectorOptions())
    .withFaceLandmarks()
    .withFaceDescriptor();

  if (!detection) {
    return showMessage('Wajah tidak terdeteksi, coba foto lain.', 'danger');
  }

  const descriptor = Array.from(detection.descriptor);

  // kirim ke backend
  const res = await fetch('/api/store-embedding', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({ user_id: userId, descriptor, label })
  });

  const data = await res.json();
  if (data.success) {
    showMessage(data.message, 'success');
    await loadFaceMatcher(); // reload matcher
    document.getElementById('register-form').reset();
    document.getElementById('reg-preview').style.display = 'none';
  } else {
    showMessage(data.message || 'Gagal menyimpan.', 'danger');
  }
});

// Absensi dengan kamera
document.getElementById('snap-btn').addEventListener('click', async () => {
  if (!modelsLoaded) return showMessage('Models belum dimuat.', 'danger');
  if (!faceMatcher) return showMessage('Belum ada wajah terdaftar.', 'warning');
  if (!currentLat || !currentLng) return showMessage('Lokasi belum terbaca, coba lagi.', 'warning');

  showMessage('Mendeteksi wajah...', 'info');

  const detection = await faceapi
    .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions())
    .withFaceLandmarks()
    .withFaceDescriptor();

  if (!detection) {
    return showMessage('Wajah tidak terdeteksi di kamera.', 'danger');
  }

  const bestMatch = faceMatcher.findBestMatch(detection.descriptor);

  if (bestMatch.label === 'unknown') {
    return showMessage('Wajah tidak dikenali. Silakan register terlebih dahulu.', 'danger');
  }

  // capture gambar untuk preview (opsional)
  const w = video.videoWidth, h = video.videoHeight;
  canvas.width = w; canvas.height = h;
  canvas.getContext('2d').drawImage(video, 0, 0, w, h);
  captured.src = canvas.toDataURL('image/png');
  captured.style.display = 'block';

  // kirim ke backend untuk validasi geofence & simpan attendance
  showMessage('Validasi lokasi...', 'info');
  const res = await fetch('/api/mark', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
    body: JSON.stringify({ user_id: bestMatch.label, lat: currentLat, lng: currentLng })
  });

  const data = await res.json();
  if (data.success) {
    showMessage(data.message, 'success');
  } else {
    showMessage(data.message || 'Gagal absen.', 'danger');
  }
});

function showMessage(msg, type) {
  messageEl.innerHTML = <div class="alert alert-${type}">${msg}</div>;
  setTimeout(() => { messageEl.innerHTML = ''; }, 5000);
}

// Init saat halaman load
loadModels();
initCam();
initGeo();
</script>
</body>
</html>