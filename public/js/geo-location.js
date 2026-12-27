/**
 * Helper lokasi absensi QR — warm GPS via watchPosition, ambil sample terbaik.
 * Dipakai di halaman Absen QR, izin pulang QR, dan pengaturan pin sekolah.
 *
 * Soft geofence memakai toleransi SERVER tetap (softToleranceM) — bukan nilai
 * accuracy dari perangkat — agar klien tidak bisa melebarkan radius.
 */
(function (global) {
    'use strict';

    var DEFAULTS = {
        watchMs: 16000,
        targetAccuracy: 35,
        highTimeout: 25000,
        lowTimeout: 15000,
        maxAccuracySubmit: 150,
        softToleranceM: 50, // selaras App\Support\Geofence::SOFT_TOLERANCE_M
    };

    function pesanGagal(err) {
        if (typeof window.isSecureContext !== 'undefined' && !window.isSecureContext) {
            return 'Lokasi hanya bisa dibaca lewat alamat aman (diawali https://). Buka aplikasi memakai alamat https, bukan http.';
        }
        if (err && err.code === 1) {
            return 'Izin lokasi ditolak. Buka pengaturan izin — ikon gembok di address bar (di HP: izin Lokasi untuk aplikasi/browser ini) — aktifkan Lokasi, lalu tekan Perbarui.';
        }
        if (err && err.code === 2) {
            return 'Lokasi belum ditemukan. Pastikan GPS/Layanan Lokasi menyala, lalu tekan Perbarui.';
        }
        if (err && err.code === 3) {
            return 'Membaca lokasi terlalu lama. Pindah ke tempat lebih terbuka, lalu tekan Perbarui.';
        }
        return 'Lokasi gagal dibaca. Tekan Perbarui untuk mencoba lagi.';
    }

    /**
     * Ambil posisi GPS terbaik dalam jendela waktu singkat.
     * @param {object} [opts]
     * @param {number} [opts.watchMs]
     * @param {number} [opts.targetAccuracy]
     * @param {function(string):void} [opts.onProgress]
     * @returns {Promise<{lat:number,lng:number,accuracy:number}>}
     */
    function getBestLocation(opts) {
        opts = opts || {};
        var watchMs = opts.watchMs != null ? opts.watchMs : DEFAULTS.watchMs;
        var targetAccuracy = opts.targetAccuracy != null ? opts.targetAccuracy : DEFAULTS.targetAccuracy;
        var onProgress = typeof opts.onProgress === 'function' ? opts.onProgress : null;

        return new Promise(function (resolve, reject) {
            if (!navigator.geolocation) {
                reject({ code: 0, message: 'Perangkat ini tidak mendukung deteksi lokasi. Coba buka lewat HP atau browser lain.' });
                return;
            }
            if (typeof window.isSecureContext !== 'undefined' && !window.isSecureContext) {
                reject({ code: 1, message: pesanGagal(null) });
                return;
            }

            var best = null;
            var watchId = null;
            var settled = false;
            var timer = null;

            function finishOk() {
                if (settled) return;
                settled = true;
                cleanup();
                if (!best) {
                    reject({ code: 2, message: pesanGagal({ code: 2 }) });
                    return;
                }
                resolve({
                    lat: best.lat,
                    lng: best.lng,
                    accuracy: best.accuracy,
                });
            }

            function finishErr(err) {
                if (settled) return;
                if (best) {
                    finishOk();
                    return;
                }
                settled = true;
                cleanup();
                if (err && err.message) {
                    reject(err);
                    return;
                }
                reject({ code: err && err.code, message: pesanGagal(err) });
            }

            function cleanup() {
                if (watchId != null && navigator.geolocation.clearWatch) {
                    try { navigator.geolocation.clearWatch(watchId); } catch (e) {}
                }
                watchId = null;
                if (timer) {
                    clearTimeout(timer);
                    timer = null;
                }
            }

            function consider(pos) {
                var c = pos.coords;
                var acc = (typeof c.accuracy === 'number' && isFinite(c.accuracy)) ? c.accuracy : 9999;
                if (!best || acc < best.accuracy) {
                    best = { lat: c.latitude, lng: c.longitude, accuracy: acc };
                }
                if (onProgress) {
                    onProgress('Menyempurnakan GPS… akurasi ~' + Math.round(best.accuracy) + ' m');
                }
                if (best.accuracy <= targetAccuracy) {
                    finishOk();
                }
            }

            if (onProgress) onProgress('Sedang membaca lokasi (GPS sedang dipanaskan)…');

            var highOpts = { enableHighAccuracy: true, timeout: DEFAULTS.highTimeout, maximumAge: 0 };

            try {
                watchId = navigator.geolocation.watchPosition(consider, function (err) {
                    if (!best && err && err.code === 1) {
                        finishErr(err);
                    }
                }, highOpts);
            } catch (e) {
                watchId = null;
            }

            navigator.geolocation.getCurrentPosition(consider, function (err) {
                if (best) return;
                if (err && err.code === 3) {
                    navigator.geolocation.getCurrentPosition(consider, function (err2) {
                        if (!best) finishErr(err2 || err);
                    }, { enableHighAccuracy: false, timeout: DEFAULTS.lowTimeout, maximumAge: 0 });
                    return;
                }
                if (!best) finishErr(err);
            }, highOpts);

            timer = setTimeout(function () {
                if (best) finishOk();
                else finishErr({ code: 3, message: pesanGagal({ code: 3 }) });
            }, watchMs);
        });
    }

    function accuracyAcceptable(accuracy, maxM) {
        maxM = maxM != null ? maxM : DEFAULTS.maxAccuracySubmit;
        if (accuracy == null || !isFinite(accuracy) || accuracy < 0) return false;
        return accuracy <= maxM;
    }

    /**
     * Baca posisi SEKALI saja (bukan menunggu akurasi membaik) — cukup titik lokasi,
     * pengecekan radius yang menentukan boleh/tidaknya absen (lihat withinRadius/nearestMatch).
     * @param {object} [opts]
     * @param {number} [opts.timeout]
     * @returns {Promise<{lat:number,lng:number,accuracy:number|null}>}
     */
    function getLocationOnce(opts) {
        opts = opts || {};
        var timeout = opts.timeout != null ? opts.timeout : 12000;

        return new Promise(function (resolve, reject) {
            if (!navigator.geolocation) {
                reject({ code: 0, message: 'Perangkat ini tidak mendukung deteksi lokasi. Coba buka lewat HP atau browser lain.' });
                return;
            }
            if (typeof window.isSecureContext !== 'undefined' && !window.isSecureContext) {
                reject({ code: 1, message: pesanGagal(null) });
                return;
            }

            var onOk = function (p) {
                var acc = (typeof p.coords.accuracy === 'number' && isFinite(p.coords.accuracy)) ? p.coords.accuracy : null;
                resolve({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: acc });
            };

            navigator.geolocation.getCurrentPosition(onOk, function (err) {
                // Timeout akurasi tinggi (butuh sinyal GPS kuat) → coba sekali lagi dengan akurasi
                // biasa, lebih cepat & sering berhasil di dalam ruangan / pakai WiFi.
                if (err && err.code === 3) {
                    navigator.geolocation.getCurrentPosition(onOk, function (err2) {
                        reject({ code: err2 && err2.code, message: pesanGagal(err2) });
                    }, { enableHighAccuracy: false, timeout: 15000, maximumAge: 60000 });
                    return;
                }
                reject({ code: err && err.code, message: pesanGagal(err) });
            }, { enableHighAccuracy: true, timeout: timeout, maximumAge: 0 });
        });
    }

    /** Soft geofence: jarak ≤ radius + toleransi server (+ bonus jam sibuk opsional). */
    function withinRadius(dist, radius, softTolerance, bonus) {
        softTolerance = softTolerance != null ? softTolerance : DEFAULTS.softToleranceM;
        bonus = bonus != null ? bonus : 0;
        return dist <= (radius + softTolerance + Math.max(0, bonus));
    }

    function effectiveRadius(radius, softTolerance, bonus) {
        softTolerance = softTolerance != null ? softTolerance : DEFAULTS.softToleranceM;
        bonus = bonus != null ? bonus : 0;
        return radius + softTolerance + Math.max(0, bonus);
    }

    /**
     * Utamakan zona yang mencakup posisi. GPS baru memilih yang terdekat, lama memilih sisa radius terbesar.
     * @param {number} lat
     * @param {number} lng
     * @param {Array<{lat:number,lng:number,radius:number,label?:string}>} points
     * @param {number} [bonus]
     * @param {boolean} [nearest]
     */
    function nearestMatch(lat, lng, points, bonus, nearest) {
        bonus = bonus != null ? bonus : 0;
        if (!points || !points.length) return null;
        var best = null;
        for (var i = 0; i < points.length; i++) {
            var p = points[i];
            var dist = (function (la1, ln1, la2, ln2) {
                var R = 6371000, dLa = (la2 - la1) * Math.PI / 180, dLn = (ln2 - ln1) * Math.PI / 180;
                var a = Math.sin(dLa / 2) * Math.sin(dLa / 2)
                    + Math.cos(la1 * Math.PI / 180) * Math.cos(la2 * Math.PI / 180) * Math.sin(dLn / 2) * Math.sin(dLn / 2);
                return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            })(p.lat, p.lng, lat, lng);
            var effective = effectiveRadius(p.radius, DEFAULTS.softToleranceM, bonus);
            var slack = effective - dist;
            var ok = dist <= effective;
            var cand = { ok: ok, dist: dist, radius: p.radius, bonus: bonus, effective: effective, label: p.label || 'Titik', point: p, _slack: slack };
            if (!best || (cand.ok && !best.ok) || (cand.ok === best.ok && (nearest ? cand.dist < best.dist : cand._slack > best._slack))) {
                best = cand;
            }
        }
        if (best) delete best._slack;
        return best;
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Khusus presensi. Jangan ubah cara admin menentukan pin atau jalur rollback.
    function readAttendance(useNew, timeout) {
        if (!useNew) return getLocationOnce({ timeout: timeout });
        return new Promise(function (resolve, reject) {
            const gps = navigator.geolocation;
            if (!gps || global.isSecureContext === false) {
                reject(new Error(pesanGagal(null)));
                return;
            }
            const started = Date.now();
            const options = { enableHighAccuracy: true, maximumAge: 0, timeout: timeout };
            let best = null, lastResort = null, first = null, id = null, done = false;
            const timer = setTimeout(function () { finish({code: 3}); }, timeout);
            function cancel() {
                best = lastResort = null;
                finish({code: 2});
            }
            function finish(err) {
                if (done) return;
                done = true;
                clearTimeout(timer);
                if (id != null) gps.clearWatch(id);
                if (global.removeEventListener) global.removeEventListener('pagehide', cancel);
                const fix = best || lastResort;
                if (fix && (!err || err.code !== 1)) resolve(fix);
                else reject(new Error(pesanGagal(err)));
            }
            function sample(position) {
                if (done) return;
                const {latitude: lat, longitude: lng, accuracy} = position.coords;
                if (!Number.isFinite(accuracy) || accuracy <= 0 || !Number.isFinite(lat) ||
                    !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return;
                // Jam HP bisa berbeda dari jam GPS. Sampel juga dianggap baru bila waktunya maju
                // seiring pencarian. Selain itu simpan sebagai pilihan terakhir, jangan dibuang.
                const ts = position.timestamp, now = Date.now();
                const fresh = ts >= started - 1000 ||
                    (first && ts > first.ts && ts - first.ts <= now - first.at + 1000);
                if (!first) first = { ts: ts, at: now };
                if (!fresh) {
                    lastResort = {lat, lng, accuracy};
                    return;
                }
                if (!best || accuracy <= best.accuracy) best = {lat, lng, accuracy};
                if (accuracy <= 25) finish();
            }
            if (global.addEventListener) global.addEventListener('pagehide', cancel);
            try {
                if (gps.watchPosition && gps.clearWatch) {
                    id = gps.watchPosition(sample, function (err) {
                        // Gangguan sesaat: tunggu posisi baru sampai batas waktu.
                        if (err && err.code === 2 && lastResort && !best) return;
                        finish(err);
                    }, options);
                    if (done && id != null) gps.clearWatch(id);
                } else {
                    gps.getCurrentPosition(function (p) { sample(p); finish({code: 2}); }, finish, options);
                }
            } catch (err) { finish(err); }
        });
    }

    function accuracyHint(accuracy) {
        if (accuracy > 100) return 'Lokasi kurang akurat (±' + Math.round(accuracy) +
            ' m). Aktifkan Lokasi presisi di izin aplikasi atau browser, lalu tekan Perbarui. ';
        return accuracy > 50 ? 'Akurasi terbatas. Coba Perbarui di tempat terbuka. ' : '';
    }

    // Tautan biasa (Maps URLs): gratis, tanpa API key. Koordinat baru terkirim saat tautan ditekan.
    function googleMapsUrl(lat, lng) {
        const valid = function (v, max) {
            return v != null && String(v).trim() !== '' && Number.isFinite(Number(v)) && Math.abs(Number(v)) <= max;
        };
        if (!valid(lat, 90) || !valid(lng, 180)) return null;
        return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(Number(lat) + ',' + Number(lng));
    }

    global.SimsGeo = {
        googleMapsUrl: googleMapsUrl,
        readAttendance: readAttendance,
        accuracyHint: accuracyHint,
        defaults: DEFAULTS,
        pesanGagal: pesanGagal,
        getBestLocation: getBestLocation,
        getLocationOnce: getLocationOnce,
        accuracyAcceptable: accuracyAcceptable,
        withinRadius: withinRadius,
        effectiveRadius: effectiveRadius,
        nearestMatch: nearestMatch,
        escapeHtml: escapeHtml,
    };
})(typeof window !== 'undefined' ? window : this);
