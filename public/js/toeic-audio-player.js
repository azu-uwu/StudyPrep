/**
 * ToeicAudioPlayer — Bộ phát âm thanh 2 lớp dùng chung cho Admin Preview & Student Exam Player.
 * Lớp 1: Nếu có resolved_audio_url -> phát trực tiếp qua HTML5 <audio>.
 * Lớp 2: Nếu chưa có file MP3 (null) -> dùng window.speechSynthesis:
 *        - Đợi onvoiceschanged để chọn giọng en-US / en-GB chuẩn.
 *        - Tách đoạn văn dài thành từng câu ngắn đọc nối tiếp qua onend (tránh lỗi Chrome ngắt giữa chừng).
 *        - Đồng bộ thanh tiến trình & nút Play/Pause.
 */
(function (global) {
    'use strict';

    var activeHtmlAudio = null;
    var activeChunks = [];
    var activeChunkIndex = 0;
    var activeSpeaking = false;
    var activePaused = false;
    var activeTimer = null;
    var activeElapsed = 0;
    var activeEstimatedDuration = 10;
    var activeCallbacks = {};
    var activeSessionId = 0;
    var cachedVoicePair = null;

    function getEnglishVoices() {
        if (!('speechSynthesis' in global)) {
            return [];
        }
        var voices = global.speechSynthesis.getVoices() || [];
        return voices.filter(function (v) {
            var lang = String(v.lang || '').toLowerCase();
            return lang.indexOf('en-us') === 0 || lang.indexOf('en-gb') === 0 || lang.indexOf('en_') === 0 || lang === 'en';
        });
    }

    function selectDualEnglishVoices() {
        var enVoices = getEnglishVoices();
        if (!enVoices.length) {
            return null;
        }

        var femaleRegex = /\b(zira|samantha|jenny|aria|victoria|karen|susan|hazel|female|woman|google us english)\b/i;
        var maleRegex = /\b(david|guy|daniel|mark|ryan|george|christopher|alex|male|man|google uk english male)\b/i;

        var femaleVoice = null;
        var maleVoice = null;

        for (var i = 0; i < enVoices.length; i++) {
            var name = String(enVoices[i].name || '');
            if (!femaleVoice && femaleRegex.test(name)) {
                femaleVoice = enVoices[i];
            }
            if (!maleVoice && maleRegex.test(name)) {
                maleVoice = enVoices[i];
            }
        }

        if (!femaleVoice) {
            femaleVoice = enVoices[0];
        }
        if (!maleVoice) {
            maleVoice = enVoices.find(function (v) { return v !== femaleVoice; }) || femaleVoice;
        }

        return {
            female: femaleVoice,
            male: maleVoice,
            sameVoiceFallback: femaleVoice === maleVoice
        };
    }

    function ensureVoicesReady(callback) {
        if (!('speechSynthesis' in global)) {
            callback(null);
            return;
        }
        var pair = cachedVoicePair || selectDualEnglishVoices();
        if (pair) {
            cachedVoicePair = pair;
            callback(pair);
            return;
        }

        var finished = false;
        var retryCount = 0;
        var finishOnce = function () {
            if (finished) return;
            var resolved = selectDualEnglishVoices();
            if (resolved || retryCount >= 3) {
                finished = true;
                cachedVoicePair = resolved;
                callback(cachedVoicePair);
            }
        };

        if (typeof global.speechSynthesis.onvoiceschanged !== 'undefined') {
            var prevHandler = global.speechSynthesis.onvoiceschanged;
            global.speechSynthesis.onvoiceschanged = function () {
                if (typeof prevHandler === 'function') {
                    try { prevHandler(); } catch (e) {}
                }
                finishOnce();
            };
        }

        // Retry theo mốc ngắn để đảm bảo trình duyệt nạp đủ danh sách giọng en-US / en-GB
        [150, 400, 800].forEach(function (delay) {
            setTimeout(function () {
                retryCount += 1;
                finishOnce();
            }, delay);
        });
    }

    function pushTextChunks(targetChunks, text, gender) {
        var clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) return;
        if (clean.length <= 160) {
            targetChunks.push({ text: clean, gender: gender });
            return;
        }

        var sentences = clean.split(/(?<=[.?!;])\s+/);
        var current = '';
        for (var i = 0; i < sentences.length; i++) {
            var s = sentences[i].trim();
            if (!s) continue;
            if ((current + ' ' + s).trim().length <= 160) {
                current = (current + ' ' + s).trim();
            } else {
                if (current) targetChunks.push({ text: current, gender: gender });
                if (s.length > 160) {
                    var words = s.split(' ');
                    var buf = '';
                    for (var w = 0; w < words.length; w++) {
                        if ((buf + ' ' + words[w]).trim().length <= 160) {
                            buf = (buf + ' ' + words[w]).trim();
                        } else {
                            if (buf) targetChunks.push({ text: buf, gender: gender });
                            buf = words[w];
                        }
                    }
                    current = buf;
                } else {
                    current = s;
                }
            }
        }
        if (current) targetChunks.push({ text: current, gender: gender });
    }

    function splitIntoSpeechChunks(rawText) {
        var text = String(rawText || '')
            .replace(/---[\s\S]*$/g, '')
            .replace(/\[Dịch[^\]]*\][\s\S]*$/gi, '')
            .replace(/\r\n|\r/g, '\n')
            .trim();

        if (!text) return [];

        // Tách lời thoại theo nhãn người nói Part 3/4 (W:, M:, M1:, M2:, W-Br:, M-Au:...) để đổi luân phiên Nữ / Nam
        var speakerTokenRegex = /(?:^|\n|\s)((?:W|M|Woman|Man)(?:\d|\-[A-Za-z]+)?)\s*:\s*/g;
        var matches = [];
        var match;
        while ((match = speakerTokenRegex.exec(text)) !== null) {
            matches.push({
                label: match[1],
                start: match.index,
                contentStart: match.index + match[0].length
            });
        }

        var chunks = [];
        if (matches.length >= 1) {
            var preamble = text.slice(0, matches[0].start).trim();
            if (preamble) {
                pushTextChunks(chunks, preamble, 'female');
            }
            for (var i = 0; i < matches.length; i++) {
                var endPos = (i + 1 < matches.length) ? matches[i + 1].start : text.length;
                var turnText = text.slice(matches[i].contentStart, endPos).trim();
                var lbl = matches[i].label.toUpperCase();
                var gender = (lbl.indexOf('W') === 0) ? 'female' : 'male';
                if (lbl === 'M2') gender = 'female'; // Nếu 2 nam nói chuyện, dùng giọng thứ 2 để phân biệt
                pushTextChunks(chunks, turnText, gender);
            }
            return chunks;
        }

        pushTextChunks(chunks, text, 'female');
        return chunks;
    }

    function stopTimers() {
        if (activeTimer) {
            clearInterval(activeTimer);
            activeTimer = null;
        }
    }

    function stopAll() {
        activeSessionId += 1;
        stopTimers();
        if (activeHtmlAudio) {
            try {
                activeHtmlAudio.onloadedmetadata = null;
                activeHtmlAudio.ontimeupdate = null;
                activeHtmlAudio.onended = null;
                activeHtmlAudio.onerror = null;
                activeHtmlAudio.pause();
                activeHtmlAudio.currentTime = 0;
            } catch (e) {}
            activeHtmlAudio = null;
        }
        activeSpeaking = false;
        activePaused = false;
        activeChunks = [];
        activeChunkIndex = 0;
        activeElapsed = 0;
        activeCallbacks = {};

        if ('speechSynthesis' in global) {
            try { global.speechSynthesis.cancel(); } catch (e) {}
        }
    }

    function speakNextChunk(voicePair, sessionId) {
        if (sessionId !== activeSessionId || !activeSpeaking || activePaused) return;
        if (activeChunkIndex >= activeChunks.length) {
            stopTimers();
            activeSpeaking = false;
            if (typeof activeCallbacks.onEnded === 'function') {
                activeCallbacks.onEnded();
            }
            return;
        }

        var chunkObj = activeChunks[activeChunkIndex];
        var chunkText = typeof chunkObj === 'string' ? chunkObj : chunkObj.text;
        var gender = (typeof chunkObj === 'object' && chunkObj.gender) ? chunkObj.gender : 'female';
        var selectedVoice = (gender === 'male') ? (voicePair && voicePair.male) : (voicePair && voicePair.female);

        var utter = new SpeechSynthesisUtterance(chunkText);
        utter.lang = (selectedVoice && selectedVoice.lang) ? selectedVoice.lang : 'en-US';
        if (selectedVoice) utter.voice = selectedVoice;
        utter.rate = activeCallbacks.rate || 0.95;
        if (voicePair && voicePair.sameVoiceFallback) {
            utter.pitch = (gender === 'male') ? 0.88 : 1.12;
        } else {
            utter.pitch = (gender === 'male') ? 0.95 : 1.05;
        }

        utter.onend = function () {
            if (sessionId !== activeSessionId || !activeSpeaking || activePaused) return;
            activeChunkIndex += 1;
            speakNextChunk(voicePair, sessionId);
        };

        utter.onerror = function () {
            if (sessionId !== activeSessionId || !activeSpeaking) return;
            activeChunkIndex += 1;
            speakNextChunk(voicePair, sessionId);
        };

        global.speechSynthesis.speak(utter);
    }

    function playSpeech(text, callbacks) {
        stopAll();
        var sessionId = activeSessionId;
        activeCallbacks = callbacks || {};
        activeChunks = splitIntoSpeechChunks(text);
        if (!activeChunks.length) {
            if (typeof activeCallbacks.onError === 'function') {
                activeCallbacks.onError('Không có nội dung transcript để đọc.');
            }
            return;
        }

        var wordCount = text.trim().split(/\s+/).length;
        activeEstimatedDuration = activeCallbacks.duration || Math.max(4, Math.round((wordCount / 130) * 60));
        activeElapsed = 0;
        activeSpeaking = true;
        activePaused = false;
        activeChunkIndex = 0;

        if (typeof activeCallbacks.onPlay === 'function') {
            activeCallbacks.onPlay(activeEstimatedDuration);
        }

        activeTimer = setInterval(function () {
            if (sessionId !== activeSessionId || !activeSpeaking || activePaused) return;
            if (activeElapsed < activeEstimatedDuration) {
                activeElapsed += 1;
                if (typeof activeCallbacks.onProgress === 'function') {
                    activeCallbacks.onProgress(activeElapsed, activeEstimatedDuration);
                }
            }
        }, 1000);

        ensureVoicesReady(function (voice) {
            if (sessionId !== activeSessionId || !activeSpeaking) return;
            speakNextChunk(voice, sessionId);
        });
    }

    function playMp3(audioEl, url, callbacks) {
        stopAll();
        var sessionId = activeSessionId;
        activeCallbacks = callbacks || {};
        if (!audioEl) {
            audioEl = new Audio();
        }
        activeHtmlAudio = audioEl;
        audioEl.src = url;

        audioEl.onloadedmetadata = function () {
            if (sessionId !== activeSessionId) return;
            var dur = isFinite(audioEl.duration) ? Math.round(audioEl.duration) : 0;
            if (typeof activeCallbacks.onMetadata === 'function') {
                activeCallbacks.onMetadata(dur);
            }
        };

        audioEl.ontimeupdate = function () {
            if (sessionId !== activeSessionId) return;
            var cur = Math.floor(audioEl.currentTime || 0);
            var dur = isFinite(audioEl.duration) ? Math.round(audioEl.duration) : 0;
            if (typeof activeCallbacks.onProgress === 'function') {
                activeCallbacks.onProgress(cur, dur);
            }
        };

        audioEl.onended = function () {
            if (sessionId !== activeSessionId) return;
            if (typeof activeCallbacks.onEnded === 'function') {
                activeCallbacks.onEnded();
            }
        };

        audioEl.onerror = function () {
            if (sessionId !== activeSessionId) return;
            var cb = activeCallbacks || {};
            // Nếu file MP3 bị thiếu (404) hoặc không tải được, tự động chuyển sang đọc văn bản/transcript
            if (cb.fallbackText) {
                console.info('Audio MP3 không khả dụng, tự động chuyển sang đọc transcript.');
                playSpeech(cb.fallbackText, cb);
                return;
            }
            if (typeof cb.onError === 'function') {
                cb.onError('Không thể tải file âm thanh MP3.');
            }
        };

        var playPromise = audioEl.play();
        if (typeof activeCallbacks.onPlay === 'function') {
            activeCallbacks.onPlay(0);
        }
        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function () {
                if (sessionId !== activeSessionId) return;
                if (typeof activeCallbacks.onPause === 'function') {
                    activeCallbacks.onPause();
                }
            });
        }
    }

    function pauseCurrent() {
        if (activeHtmlAudio) {
            activeHtmlAudio.pause();
            if (typeof activeCallbacks.onPause === 'function') {
                activeCallbacks.onPause();
            }
            return;
        }
        if (activeSpeaking) {
            activePaused = true;
            if ('speechSynthesis' in global) {
                global.speechSynthesis.cancel();
            }
            if (typeof activeCallbacks.onPause === 'function') {
                activeCallbacks.onPause();
            }
        }
    }

    function resumeCurrent() {
        if (activeHtmlAudio) {
            activeHtmlAudio.play();
            if (typeof activeCallbacks.onPlay === 'function') {
                var dur = isFinite(activeHtmlAudio.duration) ? Math.round(activeHtmlAudio.duration) : 0;
                activeCallbacks.onPlay(dur);
            }
            return;
        }
        if (activeSpeaking && activePaused) {
            var sessionId = activeSessionId;
            activePaused = false;
            if (typeof activeCallbacks.onPlay === 'function') {
                activeCallbacks.onPlay(activeEstimatedDuration);
            }
            ensureVoicesReady(function (voice) {
                if (sessionId !== activeSessionId || !activeSpeaking || activePaused) return;
                speakNextChunk(voice, sessionId);
            });
        }
    }

    function seekSeconds(delta) {
        if (activeHtmlAudio && isFinite(activeHtmlAudio.duration)) {
            var nextTime = Math.max(0, Math.min(activeHtmlAudio.duration, (activeHtmlAudio.currentTime || 0) + delta));
            activeHtmlAudio.currentTime = nextTime;
            return Math.floor(nextTime);
        }
        return null;
    }

    function seekTo(second) {
        if (activeHtmlAudio && isFinite(activeHtmlAudio.duration)) {
            activeHtmlAudio.currentTime = Math.max(0, Math.min(activeHtmlAudio.duration, second));
        }
    }

    global.ToeicAudioPlayer = {
        playMp3: playMp3,
        playSpeech: playSpeech,
        pause: pauseCurrent,
        resume: resumeCurrent,
        stop: stopAll,
        seekBy: seekSeconds,
        seekTo: seekTo,
        splitIntoChunks: splitIntoSpeechChunks,
        isSpeaking: function () { return activeSpeaking && !activePaused; },
        hasActiveHtmlAudio: function () { return Boolean(activeHtmlAudio); }
    };
})(window);

