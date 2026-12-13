/* Nexora exam: face detection, liveness challenge and face descriptor in the browser.
   Uses face-api.js (@vladmandic/face-api, free, MIT) from the jsDelivr CDN. Nothing is sent to a third party:
   the camera picture is processed on this computer; only 128 numbers + one small photo go to our server. */
(function () {
  var LIB = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/dist/face-api.js';
  var MODELS = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/model/';
  var loading = null, stream = null;

  function loadScript(src) {
    return new Promise(function (ok, bad) {
      if (window.faceapi) return ok();
      var s = document.createElement('script');
      s.src = src; s.async = true; s.onload = ok;
      s.onerror = function () { bad(new Error('Could not load the face library. Check your internet connection.')); };
      document.head.appendChild(s);
    });
  }

  function load() {
    if (!loading) {
      loading = loadScript(LIB).then(function () {
        return Promise.all([
          faceapi.nets.tinyFaceDetector.loadFromUri(MODELS),
          faceapi.nets.faceLandmark68Net.loadFromUri(MODELS),
          faceapi.nets.faceRecognitionNet.loadFromUri(MODELS)
        ]);
      }).catch(function (e) { loading = null; throw e; });
    }
    return loading;
  }

  function startCamera(video) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      return Promise.reject(new Error('This browser cannot use the camera. Use the latest Chrome, Edge or Firefox (on https or localhost).'));
    }
    var go = stream && stream.active ? Promise.resolve(stream)
      : navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' }, audio: false });
    return go.then(function (s) {
      stream = s; video.srcObject = s; video.muted = true; video.playsInline = true;
      return video.play().then(function () {
        if (video.readyState >= 2) return;
        return new Promise(function (r) { video.onloadeddata = r; });
      });
    }).catch(function (e) {
      if (e && (e.name === 'NotAllowedError' || e.name === 'SecurityError')) throw new Error('Camera permission was refused. Allow the camera for this site (lock icon in the address bar) and try again.');
      if (e && e.name === 'NotFoundError') throw new Error('No camera was found. Connect a webcam and try again.');
      throw e;
    });
  }
  function stopCamera() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } }

  function opts(size) { return new faceapi.TinyFaceDetectorOptions({ inputSize: size || 320, scoreThreshold: 0.5 }); }

  /* small JPEG of the current frame (for the admin's review) */
  function snapshot(video) {
    var w = 320, h = Math.round(w * (video.videoHeight || 480) / (video.videoWidth || 640));
    var c = document.createElement('canvas'); c.width = w; c.height = h;
    c.getContext('2d').drawImage(video, 0, 0, w, h);
    return c.toDataURL('image/jpeg', 0.75);
  }

  function dist(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }
  /* head turn: 0.5 = straight; > 0.5 = turned to the person's left, < 0.5 = to the right (camera picture is not mirrored) */
  function yaw(pts) { var l = pts[0].x, r = pts[16].x; return (pts[30].x - l) / ((r - l) || 1); }
  /* mouth opening: inner lip gap / mouth width (about 0 when closed, 0.4+ when open wide) */
  function mar(pts) { return dist(pts[62], pts[66]) / (dist(pts[60], pts[64]) || 1); }

  function countFaces(video) {
    return faceapi.detectAllFaces(video, opts(320)).then(function (r) { return r.length; });
  }

  /* one face with its descriptor, or null */
  function describe(video) {
    return faceapi.detectSingleFace(video, opts(416)).withFaceLandmarks().withFaceDescriptor()
      .then(function (r) { return r ? { descriptor: Array.prototype.slice.call(r.descriptor), box: r.detection.box } : null; });
  }

  /* during the exam: number of faces + descriptor of the main face + a photo */
  function check(video) {
    return faceapi.detectAllFaces(video, opts(416)).withFaceLandmarks().withFaceDescriptors().then(function (all) {
      var out = { faces: all.length, descriptor: null, photo: snapshot(video) };
      if (all.length) {
        all.sort(function (a, b) { return b.detection.box.area - a.detection.box.area; });
        out.descriptor = Array.prototype.slice.call(all[0].descriptor);
      }
      return out;
    });
  }

  function shuffle(a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), t = a[i]; a[i] = a[j]; a[j] = t; } return a; }

  /*
   * Liveness: random order of "turn left", "turn right", "open mouth", then "look straight" where the face is captured.
   * onStep(stepIndex, steps, message) updates the screen. Resolves {descriptor, photo}.
   */
  function liveness(video, onStep) {
    var steps = shuffle(['left', 'right', 'mouth']).concat(['center']);
    var TEXT = {
      left: 'Slowly turn your head to your LEFT',
      right: 'Slowly turn your head to your RIGHT',
      mouth: 'Open your mouth wide, then close it',
      center: 'Look straight at the camera and keep still'
    };
    var idx = 0, started = Date.now(), stepStart = Date.now(), opened = false, centerHits = 0, multi = 0;
    var LIMIT = 25000;   /* 25 s per step */

    return new Promise(function (resolve, reject) {
      onStep(0, steps, TEXT[steps[0]]);
      function next() { idx++; stepStart = Date.now(); centerHits = 0; opened = false; if (idx < steps.length) onStep(idx, steps, TEXT[steps[idx]]); }
      function tick() {
        if (Date.now() - stepStart > LIMIT) return reject(new Error('Time out on: "' + TEXT[steps[idx]] + '". Please try again with good light on your face.'));
        faceapi.detectAllFaces(video, opts(320)).withFaceLandmarks().then(function (all) {
          if (all.length > 1) { if (++multi > 6) return reject(new Error('More than one face is in the camera. Only you may be in the picture.')); onStep(idx, steps, 'Only one person may be in the camera'); return setTimeout(tick, 120); }
          if (!all.length) { onStep(idx, steps, 'No face found - move closer and face the light'); return setTimeout(tick, 120); }
          multi = 0;
          var pts = all[0].landmarks.positions, y = yaw(pts), m = mar(pts), step = steps[idx];
          onStep(idx, steps, step === 'mouth' && opened ? 'Good - now close your mouth' : TEXT[step]);
          if (step === 'left' && y > 0.66) next();
          else if (step === 'right' && y < 0.34) next();
          else if (step === 'mouth') {
            /* open wide, then close again */
            if (m > 0.35) opened = true;
            else if (opened && m < 0.15) next();
          } else if (step === 'center') {
            if (y > 0.42 && y < 0.58) centerHits++; else centerHits = 0;
            if (centerHits >= 3) {
              onStep(idx, steps, 'Capturing your face...');
              /* average of 3 descriptors gives a steadier result */
              var got = [];
              var grab = function () {
                return describe(video).then(function (d) {
                  if (d) got.push(d.descriptor);
                  if (got.length < 3 && Date.now() - stepStart < LIMIT) return grab();
                });
              };
              return grab().then(function () {
                if (!got.length) return reject(new Error('Your face could not be captured. Please try again.'));
                var avg = got[0].map(function (_, i) { return got.reduce(function (s, g) { return s + g[i]; }, 0) / got.length; });
                onStep(steps.length, steps, 'Done');
                resolve({ descriptor: avg, photo: snapshot(video), seconds: Math.round((Date.now() - started) / 1000) });
              }, reject);
            }
          }
          if (idx < steps.length) setTimeout(tick, 80);
        }).catch(reject);
      }
      tick();
    });
  }

  window.NxFace = { load: load, startCamera: startCamera, stopCamera: stopCamera, liveness: liveness, check: check, countFaces: countFaces, snapshot: snapshot };
})();
