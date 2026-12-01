window.createStudyPrepListeningPlayer = function (audio, render) {
    const engine = window.ToeicAudioPlayer;
    let source = null;
    let phase = 'idle';
    let fileFailed = false;
    let playing = false;
    let current = 0;
    let duration = 0;
    let revision = 0;

    function passage() {
        return (source?.clips ?? []).map((clip) => clip.text).join('\n').trim();
    }

    function preferredPhase() {
        if (source?.audio_url && !fileFailed) return 'file';
        return passage() ? 'passage' : 'unavailable';
    }

    function show(message = '') {
        const displayedPhase = phase === 'idle' ? preferredPhase() : phase;
        const mode = ['passage', 'questions'].includes(displayedPhase)
            ? 'speech'
            : displayedPhase;

        render({ mode, playing, current, duration, message });
    }

    function clearAudioHandlers() {
        audio.onloadedmetadata = null;
        audio.ontimeupdate = null;
        audio.onended = null;
        audio.onerror = null;
    }

    function stop() {
        revision += 1;
        clearAudioHandlers();
        if (source && engine) engine.stop();

        phase = 'idle';
        playing = false;
        current = 0;
        duration = 0;
        show();
    }

    function setSource(question) {
        if (source?.audio_key === question.audio_key) return;

        stop();
        source = question;
        fileFailed = false;

        if (preferredPhase() === 'unavailable') {
            show('Câu này thiếu cả audio và lời thoại trong cơ sở dữ liệu.');
        } else if (!engine) {
            show('Thiếu file js/toeic-audio-player.js.');
        } else {
            show();
        }
    }

    function start(nextPhase) {
        const useFile = nextPhase === 'file';
        const text = nextPhase === 'questions'
            ? (source.read_aloud ?? []).join('\n')
            : passage();

        if (!useFile && (!window.speechSynthesis || !window.SpeechSynthesisUtterance)) {
            stop();
            show('Trình duyệt này chưa hỗ trợ phát giọng đọc.');
            return;
        }

        const playback = ++revision;
        const label = nextPhase === 'questions' ? 'Đang đọc câu hỏi và lựa chọn…' : '';
        phase = nextPhase;
        current = 0;
        duration = 0;
        clearAudioHandlers();

        const callbacks = {
            onPlay(length) {
                if (playback !== revision) return;
                playing = true;
                duration = Number(length) || 0;
                show(label);
            },

            onMetadata(length) {
                if (playback !== revision) return;
                duration = Number(length) || 0;
                show(label);
            },

            onProgress(position, length) {
                if (playback !== revision) return;
                current = Number(position) || 0;
                duration = Number(length) || duration;
                show(label);
            },

            onPause() {
                if (playback !== revision || !useFile) return;
                playing = false;

                if (audio.error) {
                    callbacks.onError('Không tải được audio.');
                } else {
                    show('Chưa phát được audio. Bấm Nghe để thử lại.');
                }
            },

            onEnded() {
                if (playback !== revision) return;

                if (nextPhase !== 'questions' && source.read_aloud?.some((line) => line.trim())) {
                    start('questions');
                    return;
                }

                stop();
                show('Đã phát xong. Bấm Nghe để phát lại từ đầu.');
            },

            onError(message) {
                if (playback !== revision) return;
                stop();

                if (useFile && passage()) {
                    fileFailed = true;
                    start('passage');
                    return;
                }

                show(message);
            },
        };

        if (useFile) {
            engine.playMp3(audio, source.audio_url, callbacks);
        } else {
            engine.playSpeech(text, callbacks);
        }
    }

    function toggle() {
        if (!source || !engine || preferredPhase() === 'unavailable') return;

        if (playing) {
            if (phase === 'file') {
                audio.pause();
                playing = false;
                current = audio.currentTime;
                show('Đã tạm dừng.');
            } else {
                stop();
                show('Đã dừng. Bấm Nghe để phát lại từ đầu.');
            }
            return;
        }

        if (phase === 'file' && current > 0 && engine.hasActiveHtmlAudio()) {
            const playback = revision;

            audio.play().then(() => {
                if (playback !== revision) return;
                playing = true;
                show();
            }).catch(() => {
                if (playback === revision) {
                    show('Chưa phát tiếp được audio. Bấm Nghe để thử lại.');
                }
            });

            return;
        }

        start(preferredPhase());
    }

    function seek(seconds) {
        if (phase !== 'file' || !engine?.hasActiveHtmlAudio() || duration <= 0) return;

        engine.seekTo(seconds);
        current = audio.currentTime;
        show();
    }

    return { setSource, toggle, seek, stop };
};
