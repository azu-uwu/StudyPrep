<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>StudyPrep - {{ $partTitle }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=nunito:400,600,700,800,900|instrument-sans:400,500,600,700">
    <link rel="stylesheet" href="{{ asset('css/studyprep-core.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/nghe-lam-bai.css') }}">
</head>

<body class="sp-listening-exam-page">
    <header class="sp-lexam-header">
        <div class="sp-lexam-header-left">
            <a href="{{ route('luyen-tap.nghe') }}" class="sp-lexam-logo-link" title="StudyPrep">
                <img class="sp-sidebar__logo sp-lexam-logo-img"
                     src="{{ asset('images/logo.svg') }}" alt="StudyPrep">
            </a>

            <a href="{{ route('luyen-tap.nghe') }}" class="sp-lexam-close-btn"
               title="Thoát bài luyện tập" onclick="return confirmExit()">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.5"
                     stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </a>
        </div>

        <div class="sp-lexam-progress-bar-wrap" title="Tiến độ bài làm">
            <div class="sp-lexam-progress-bar-fill" id="progressBarFill" style="width: 0%;"></div>
        </div>

        <div class="sp-lexam-header-right">
            <button type="button" class="sp-lexam-gear-btn" title="Cài đặt">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                </svg>
            </button>
        </div>
    </header>

    <main class="sp-lexam-main-wrap">
        @if ($errors->any())
            <p role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($questions === [])
            <p role="status">Chưa có câu hỏi có thể làm trong phần này.</p>
            <a href="{{ route('luyen-tap.nghe') }}">Chọn Part khác</a>
        @else
            <div class="sp-lexam-nav-row">
                <button type="button" class="sp-lexam-nav-btn" id="prevBtn"
                        onclick="prevQuestion()" disabled>
                    &larr; Câu trước
                </button>

                @if ($isReview)
                    <span>Ôn lại câu sai</span>
                @endif

                <button type="button" class="sp-lexam-nav-btn" id="nextBtn"
                        onclick="nextQuestion()">
                    Câu sau &rarr;
                </button>
            </div>

            <div class="sp-lexam-grid">
                <div class="sp-lexam-media-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px;">
                        <h2 class="sp-lexam-qnum-title" id="questionTitle" style="margin: 0;">
                            Câu {{ $questions[0]['question_number'] }}
                        </h2>
                        <span id="questionPartPill"
                              style="font-size: 12px; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: #e0f2fe; color: #0369a1;">
                            {{ $questions[0]['part'] }}
                        </span>
                    </div>

                    <audio id="studentMp3Player" preload="metadata" hidden></audio>

                    <div class="sp-lexam-audio-player">
                        <button type="button" class="sp-audio-ctrl-btn" id="audioBackBtn"
                                title="Tua lùi 5 giây" onclick="rewindAudio(5)">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2.3"
                                 stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="11 19 2 12 11 5"></polyline>
                                <polyline points="22 19 13 12 22 5"></polyline>
                            </svg>
                        </button>

                        <button type="button" class="sp-audio-play-btn" id="audioPlayBtn"
                                title="Nghe" aria-label="Nghe" onclick="togglePlayAudio()">
                            <svg id="playIcon" width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <polygon points="5 3 19 12 5 21 5 3"></polygon>
                            </svg>
                            <svg id="pauseIcon" width="18" height="18" viewBox="0 0 24 24"
                                 fill="currentColor" style="display: none;">
                                <rect x="6" y="4" width="4" height="16"></rect>
                                <rect x="14" y="4" width="4" height="16"></rect>
                            </svg>
                        </button>

                        <button type="button" class="sp-audio-ctrl-btn" id="audioForwardBtn"
                                title="Tua tới 5 giây" onclick="forwardAudio(5)">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2.3"
                                 stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="13 19 22 12 13 5"></polyline>
                                <polyline points="2 19 11 12 2 5"></polyline>
                            </svg>
                        </button>

                        <span class="sp-audio-time-txt" id="audioCurrentTime">—</span>

                        <div class="sp-audio-slider-wrap">
                            <input type="range" class="sp-audio-slider" id="audioSlider"
                                   min="0" max="0" value="0" aria-label="Vị trí phát audio"
                                   oninput="onAudioSliderChange(this.value)">
                        </div>

                        <span class="sp-audio-time-txt" id="audioTotalDuration">—</span>
                    </div>

                    <p id="audioStatus" role="status"></p>

                    <div class="sp-lexam-photo-wrap" id="photoWrap" style="display: none;">
                        <img alt="Hình minh họa bài nghe" class="sp-lexam-photo-img" id="questionPhoto">
                    </div>
                    <p id="photoStatus" role="status" hidden>
                        Ảnh của câu Part 1 chưa có hoặc không tải được.
                    </p>
                </div>

                <div class="sp-lexam-answer-card">
                    <h3 class="sp-answer-card-title">Chọn đáp án</h3>

                    <div id="questionStemBox"
                         style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 14.5px; font-weight: 700; color: #0f172a; line-height: 1.55;">
                    </div>

                    <div class="sp-answer-options-list" id="answerOptionsList"></div>
                </div>
            </div>

            <div class="sp-lexam-submit-bar" id="submitExamBar" style="display: none;">
                <button type="button" class="sp-lexam-finish-btn" onclick="submitExam()">
                    <span>Nộp bài &amp; Xem đáp án</span>
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </div>

            <form id="listeningExamForm" action="{{ route('luyen-tap.nghe.nop-bai') }}"
                  method="POST" hidden>
                @csrf
                <input type="hidden" name="run_id" value="{{ $runId }}">
            </form>
        @endif
    </main>

    @if ($questions !== [])
        <script src="{{ asset('js/toeic-audio-player.js') }}"></script>
        <script src="{{ asset('js/listening-player.js') }}"></script>
        <script>
            const questionsData = {{ \Illuminate\Support\Js::from($questions) }};
            const userAnswers = {{ \Illuminate\Support\Js::from((object) $userAnswers) }};
            const form = document.getElementById('listeningExamForm');
            const audio = document.getElementById('studentMp3Player');
            const slider = document.getElementById('audioSlider');
            const playButton = document.getElementById('audioPlayBtn');
            const photoWrap = document.getElementById('photoWrap');
            const photo = document.getElementById('questionPhoto');
            const photoStatus = document.getElementById('photoStatus');
            const stem = document.getElementById('questionStemBox');
            const answersContainer = document.getElementById('answerOptionsList');
            const previousButton = document.getElementById('prevBtn');
            const nextButton = document.getElementById('nextBtn');

            function buildPages(questions) {
                const pages = [];

                for (const question of questions) {
                    const lastPage = pages.at(-1);

                    if (
                        question.part_number >= 3
                        && lastPage?.[0].part_number === question.part_number
                        && lastPage[0].audio_key === question.audio_key
                    ) {
                        lastPage.push(question);
                    } else {
                        pages.push([question]);
                    }
                }

                return pages;
            }

            const pages = buildPages(questionsData);
            let currentPage = 0;
            let submitting = false;

            function formatTime(seconds) {
                const whole = Math.floor(seconds);
                const pad = (value) => String(value).padStart(2, '0');
                return pad(Math.floor(whole / 60)) + ':' + pad(whole % 60);
            }

            const player = window.createStudyPrepListeningPlayer(audio, (state) => {
                const fileMode = state.mode === 'file';
                const canSeek = fileMode && state.duration > 0;
                const playLabel = state.playing
                    ? (fileMode ? 'Tạm dừng' : 'Dừng giọng đọc')
                    : 'Nghe / Nghe lại';

                document.getElementById('playIcon').style.display = state.playing ? 'none' : 'block';
                document.getElementById('pauseIcon').style.display = state.playing ? 'block' : 'none';
                playButton.title = playLabel;
                playButton.setAttribute('aria-label', playLabel);
                playButton.disabled = state.mode === 'unavailable';

                document.getElementById('audioStatus').textContent = state.message
                    || (state.mode === 'speech' ? 'Phát giọng đọc từ lời thoại.' : '');

                document.getElementById('audioCurrentTime').textContent =
                    fileMode ? formatTime(state.current) : '—';

                document.getElementById('audioTotalDuration').textContent =
                    fileMode ? formatTime(state.duration) : '—';

                slider.max = state.duration;
                slider.value = state.current;
                slider.disabled = !canSeek;

                for (const id of ['audioBackBtn', 'audioForwardBtn']) {
                    document.getElementById(id).disabled = !canSeek;
                }
            });

            function renderOptions(question, container) {
                container.replaceChildren();

                for (const [letter, text] of Object.entries(question.options)) {
                    const chosen = userAnswers[question.id] === letter;
                    const row = document.createElement('div');
                    row.className = 'sp-answer-option-row';
                    row.tabIndex = 0;
                    row.setAttribute('role', 'button');
                    row.setAttribute('aria-pressed', String(chosen));

                    const circle = document.createElement('div');
                    circle.className = 'sp-answer-circle' + (chosen ? ' is-user-selected' : '');
                    circle.textContent = letter;
                    row.append(circle);

                    if (text) {
                        const option = document.createElement('span');
                        option.lang = 'en';
                        option.textContent = text;
                        row.append(option);
                    }

                    const select = () => {
                        const optionIndex = Object.keys(question.options).indexOf(letter);
                        userAnswers[question.id] = letter;
                        renderOptions(question, container);
                        container.children[optionIndex]?.focus();
                    };

                    row.addEventListener('click', select);
                    row.addEventListener('keydown', (event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            select();
                        }
                    });

                    container.append(row);
                }
            }

            function renderQuestion() {
                const page = pages[currentPage];
                const first = page[0];
                const last = page.at(-1);
                const isGroup = first.part_number >= 3;
                const isLastPage = currentPage === pages.length - 1;

                document.getElementById('questionTitle').textContent = page.length > 1
                    ? 'Câu ' + first.question_number + '–' + last.question_number
                    : 'Câu ' + first.question_number;

                document.getElementById('questionPartPill').textContent = first.part;
                document.getElementById('progressBarFill').style.width =
                    (last.question_number * 100 / questionsData.length) + '%';

                previousButton.disabled = currentPage === 0;
                previousButton.textContent = isGroup ? '← Đoạn trước' : '← Câu trước';
                nextButton.textContent = isLastPage
                    ? 'Nộp bài →'
                    : (isGroup ? 'Đoạn sau →' : 'Câu sau →');

                document.getElementById('submitExamBar').style.display = isLastPage ? 'flex' : 'none';

                photoWrap.style.display = first.image ? 'block' : 'none';
                photoStatus.hidden = first.part_number !== 1 || Boolean(first.image);

                if (first.image) {
                    photo.src = first.image;
                } else {
                    photo.removeAttribute('src');
                }

                stem.style.display = !isGroup && first.content ? 'block' : 'none';
                stem.textContent = isGroup ? '' : first.content;
                answersContainer.replaceChildren();

                if (isGroup) {
                    for (const question of page) {
                        const block = document.createElement('section');
                        const heading = stem.cloneNode(false);
                        heading.removeAttribute('id');
                        heading.style.display = 'block';
                        heading.textContent = question.question_number + '. ' + question.content;
                        heading.lang = 'en';

                        const options = document.createElement('div');
                        options.className = 'sp-answer-options-list';
                        renderOptions(question, options);
                        block.append(heading, options);
                        answersContainer.append(block);
                    }
                } else {
                    renderOptions(first, answersContainer);
                }

                player.setSource(first);
            }

            function prevQuestion() {
                if (currentPage > 0) {
                    currentPage--;
                    renderQuestion();
                }
            }

            function nextQuestion() {
                if (currentPage === pages.length - 1) {
                    submitExam();
                } else {
                    currentPage++;
                    renderQuestion();
                }
            }

            function submitExam() {
                if (submitting) return;
                submitting = true;

                for (const question of questionsData) {
                    const choice = userAnswers[question.id];
                    if (!Object.hasOwn(question.options, choice)) continue;

                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'answers[' + question.id + ']';
                    input.value = choice;
                    form.append(input);
                }

                player.stop();
                form.submit();
            }

            function confirmExit() {
                return Object.keys(userAnswers).length === 0
                    || window.confirm('Thoát bài luyện nghe? Kết quả đang làm sẽ không được lưu.');
            }

            function togglePlayAudio() {
                player.toggle();
            }

            function rewindAudio(seconds) {
                player.seek(audio.currentTime - seconds);
            }

            function forwardAudio(seconds) {
                player.seek(audio.currentTime + seconds);
            }

            function onAudioSliderChange(seconds) {
                player.seek(Number(seconds));
            }

            photo.addEventListener('error', () => {
                if (pages[currentPage][0].part_number === 1) {
                    photoWrap.style.display = 'none';
                    photoStatus.hidden = false;
                }
            });

            window.addEventListener('pagehide', player.stop);
            renderQuestion();
        </script>
    @endif

    <script>
        function confirmExit() {
            return typeof userAnswers === 'undefined'
                || Object.keys(userAnswers).length === 0
                || window.confirm('Thoát bài luyện nghe? Kết quả đang làm sẽ không được lưu.');
        }
    </script>
</body>
</html>
