@once
    <style>
        .viet-history__button {
            min-height: 36px;
            padding: 6px 12px;
            border: 1px solid #d7ccfa;
            border-radius: 8px;
            background: #f8f5ff;
            color: #5030b4;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .viet-history__button:disabled {
            opacity: .75;
            cursor: wait;
        }

        .viet-history__button:focus-visible {
            outline: 2px solid #6549dc;
            outline-offset: 2px;
        }

        .viet-evaluation {
            width: min(660px, calc(100% - 24px));
            max-height: min(82dvh, 760px);
            margin: auto;
            padding: 0;
            border: 1px solid #dad6ec;
            border-radius: 16px;
            box-shadow: 0 18px 54px #28254c44;
            color: #172033;
            background: #fff;
        }

        .viet-evaluation[open] {
            display: flex;
            flex-direction: column;
        }

        .viet-evaluation::backdrop {
            background: #22193688;
        }

        .viet-evaluation__header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            border-bottom: 1px solid #ede9fa;
        }

        .viet-evaluation h2 {
            margin: 0;
            font-size: 1.125rem;
        }

        .viet-evaluation__body {
            min-height: 0;
            overflow-y: auto;
            padding: 18px;
        }

        .viet-evaluation__body p {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .viet-evaluation__score {
            display: inline-block;
            margin-top: 0;
            padding: 6px 12px;
            border-radius: 8px;
            background: #eee7ff;
            color: #5030b4;
            font-weight: 800;
        }

        .viet-evaluation__criterion {
            margin-top: 14px;
            padding: 1px 0 1px 12px;
            border-left: 3px solid #c7b7ff;
        }

        .viet-evaluation__criterion h3 {
            margin: 0;
        }

        .viet-evaluation__status-box {
            margin-bottom: 14px;
            padding: 12px 14px;
            border-radius: 10px;
            background: #f5f8ff;
            border: 1px solid #dce7f5;
        }

        .viet-evaluation__status-box--error {
            background: #fff8f8;
            border-color: #eecfd2;
            color: #9f282f;
        }

        .viet-evaluation__essay {
            margin: 10px 0 14px;
            padding: 12px;
            border-radius: 8px;
            background: #f7f7fc;
            border: 1px solid #e5e7f2;
        }
    </style>

    @push('scripts')
        <script src="{{ asset('js/danh-gia-viet.js') }}" defer></script>
    @endpush
@endonce

<dialog class="viet-evaluation" aria-labelledby="viet-evaluation-title" data-viet-dialog>
    <header class="viet-evaluation__header">
        <h2 id="viet-evaluation-title">Kết quả đánh giá AI</h2>

        <form method="dialog">
            <button class="viet-history__button" type="submit">Đóng</button>
        </form>
    </header>

    <div class="viet-evaluation__body" data-viet-evaluation-content aria-live="polite"></div>
</dialog>
