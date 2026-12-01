(() => {
    const players = [...document.querySelectorAll('[data-listening-player]')];
    const form = document.querySelector('[data-listening-form]');
    const speech = window.speechSynthesis;
    const canSpeak = Boolean(speech && window.SpeechSynthesisUtterance);

    let activePlayer = null;
    let activeUtterance = null;
    let playbackNumber = 0;
    let nextClipTimer;

    function setPlayerState(player, message, playing = false) {
        player.querySelector('[data-listening-status]').textContent = message;
        player.querySelector('[data-listening-play]').disabled = playing;
        player.querySelector('[data-listening-stop]').disabled = !playing;
    }

    function cancelSpeech(message = '') {
        playbackNumber++;
        clearTimeout(nextClipTimer);

        if (activePlayer) {
            setPlayerState(activePlayer, message);
            activePlayer = null;
            speech.cancel();
        }

        activeUtterance = null;
    }

    function stopAudio(except = null) {
        for (const player of players) {
            const audio = player.querySelector('audio');

            if (audio && audio !== except) {
                audio.pause();
            }
        }
    }

    function chunksFor(clip) {
        const chunks = [];
        let text = '';

        for (const word of clip.text.trim().split(/\s+/u)) {
            if (text && text.length + word.length + 1 > 155) {
                chunks.push({ speaker: clip.speaker, text });
                text = '';
            }

            text = text ? `${text} ${word}` : word;
        }

        if (text) {
            chunks.push({ speaker: clip.speaker, text });
        }

        return chunks;
    }

    function playSpeech(player) {
        cancelSpeech();
        stopAudio();

        const clips = JSON.parse(player.dataset.clips).flatMap(chunksFor);
        if (!clips.length) return;

        const voices = speech.getVoices().filter((voice) => /^en(?:[-_]|$)/i.test(voice.lang));
        voices.sort((a, b) => Number(b.lang === 'en-US') - Number(a.lang === 'en-US'));

        const stopAt = playbackNumber;
        activePlayer = player;
        setPlayerState(player, 'Đang phát…', true);

        function playClip(index) {
            if (stopAt !== playbackNumber) return;

            if (index === clips.length) {
                activePlayer = activeUtterance = null;
                setPlayerState(player, 'Đã phát xong. Bấm Nghe để nghe lại.');
                return;
            }

            const clip = clips[index];
            const voice = voices.length ? voices[clip.speaker % voices.length] : undefined;

            activeUtterance = new window.SpeechSynthesisUtterance(clip.text);
            activeUtterance.lang = voice?.lang ?? 'en-US';
            activeUtterance.rate = 0.95;

            if (voice) {
                activeUtterance.voice = voice;
            }

            activeUtterance.onend = () => {
                if (stopAt === playbackNumber) {
                    nextClipTimer = window.setTimeout(() => playClip(index + 1), 180);
                }
            };

            activeUtterance.onerror = () => {
                if (stopAt === playbackNumber) {
                    cancelSpeech('Không phát được. Hãy kiểm tra giọng tiếng Anh trên thiết bị.');
                }
            };

            speech.speak(activeUtterance);
        }

        playClip(0);
    }

    for (const player of players) {
        const audio = player.querySelector('audio');

        audio?.addEventListener('play', () => {
            cancelSpeech();
            stopAudio(audio);
        });

        audio?.addEventListener('error', () => {
            player.querySelector('[data-listening-status]').textContent =
                'Không tải được audio. Hãy thử nút Đọc lời thoại nếu có.';
        });

        const controls = player.querySelector('[data-listening-tts-controls]');
        if (!controls) continue;

        if (!canSpeak) {
            if (!audio) {
                player.querySelector('[data-listening-status]').textContent =
                    'Trình duyệt này chưa hỗ trợ đọc lời thoại. Hãy thử Chrome hoặc Edge.';
            }
            continue;
        }

        controls.hidden = false;
        player.querySelector('[data-listening-play]')
            .addEventListener('click', () => playSpeech(player));

        player.querySelector('[data-listening-stop]')
            .addEventListener('click', () => cancelSpeech('Đã dừng.'));
    }

    if (canSpeak) speech.getVoices();

    window.addEventListener('pagehide', () => {
        cancelSpeech();
        stopAudio();
    });

    form?.addEventListener('submit', () => {
        cancelSpeech();
        stopAudio();
    });

    const pagination = form?.querySelector('[data-listening-pagination]');
    const pages = [...(form?.querySelectorAll('[data-listening-page]') ?? [])];
    if (!form || !pagination || !pages.length) return;

    const prev = pagination.querySelector('[data-listening-prev]');
    const next = pagination.querySelector('[data-listening-next]');
    const position = pagination.querySelector('[data-listening-position]');
    const progress = form.querySelector('[data-listening-progress]');

    let pageIndex = 0;

    function showPage(index, moveFocus = false) {
        cancelSpeech();
        stopAudio();

        pageIndex = index;
        pages.forEach((page, pageNumber) => {
            page.hidden = pageNumber !== index;
        });

        prev.disabled = index === 0;
        next.disabled = index === pages.length - 1;
        position.textContent = `${index + 1} / ${pages.length}`;

        if (moveFocus) {
            pages[index].querySelector('h2').focus();
        }
    }

    function updateProgress() {
        const answered = form.querySelectorAll('input[type="radio"]:checked').length;
        progress.textContent = `${answered} / ${form.dataset.total} đã chọn`;
    }

    prev.addEventListener('click', () => showPage(pageIndex - 1, true));
    next.addEventListener('click', () => showPage(pageIndex + 1, true));
    form.addEventListener('change', updateProgress);

    pagination.hidden = pages.length < 2;
    showPage(0);
    updateProgress();
})();
