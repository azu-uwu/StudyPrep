<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">

    <title>
        StudyPrep - Tổng kết học tập
    </title>
</head>

<body style="
    margin: 0;
    padding: 24px 12px;
    background: #f3f6fc;
    font-family: Arial, sans-serif;
    color: #111c2d;
">

<table
    width="100%"
    cellpadding="0"
    cellspacing="0"
    role="presentation"
>
    <tr>
        <td align="center">

            <table
                width="100%"
                cellpadding="0"
                cellspacing="0"
                role="presentation"
                style="
                    max-width: 600px;
                    background: #ffffff;
                    border: 1px solid #e5eaf3;
                    border-radius: 14px;
                    overflow: hidden;
                "
            >

                {{-- HEADER --}}
                <tr>
                    <td style="
                        background: #0076fe;
                        color: white;
                        padding: 30px 20px;
                        text-align: center;
                    ">

                        <h1 style="
                            margin: 0;
                            font-size: 30px;
                        ">
                            StudyPrep
                        </h1>

                        <p style="
                            margin: 12px 0 0;
                            font-size: 15px;
                        ">
                            Tổng kết học tập hằng tuần
                        </p>

                    </td>
                </tr>

                {{-- NỘI DUNG --}}
                <tr>
                    <td style="padding: 24px;">

                        <h2 style="font-size: 20px;">
                            Xin chào {{ $user->full_name }}!
                        </h2>

                        <p style="
                            font-size: 15px;
                            line-height: 1.7;
                        ">
                            Cùng nhìn lại hành trình học TOEIC
                            của bạn trong tuần vừa qua.
                        </p>

                        <p style="
                            color: #64748b;
                            font-size: 13px;
                        ">
                            Từ {{ $summary['start_date'] }}
                            đến {{ $summary['end_date'] }}
                        </p>

                        {{-- THỐNG KÊ --}}
                        <table
                            width="100%"
                            cellpadding="8"
                            cellspacing="0"
                            role="presentation"
                        >

                            <tr>
                                <td width="50%">
                                    <div style="
                                        background: #eef5ff;
                                        border-radius: 10px;
                                        padding: 18px;
                                    ">

                                        <strong style="
                                            font-size: 28px;
                                            color: #0076fe;
                                        ">
                                            {{ $summary['completed_attempts'] }}
                                        </strong>

                                        <p style="
                                            font-size: 13px;
                                            margin: 8px 0 0;
                                        ">
                                            Bài đã hoàn thành
                                        </p>

                                    </div>
                                </td>

                                <td width="50%">
                                    <div style="
                                        background: #eefbf4;
                                        border-radius: 10px;
                                        padding: 18px;
                                    ">

                                        <strong style="
                                            font-size: 28px;
                                            color: #16a34a;
                                        ">
                                            {{ $summary['correct_questions'] }}
                                        </strong>

                                        <p style="
                                            font-size: 13px;
                                            margin: 8px 0 0;
                                        ">
                                            Câu đúng Nghe & Đọc
                                        </p>

                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td width="50%">
                                    <div style="
                                        background: #f3efff;
                                        border-radius: 10px;
                                        padding: 18px;
                                    ">

                                        <strong style="
                                            font-size: 28px;
                                            color: #7c3aed;
                                        ">
                                            {{ $summary['accuracy'] === null
                                                ? '—'
                                                : $summary['accuracy'] . '%' }}
                                        </strong>

                                        <p style="
                                            font-size: 13px;
                                            margin: 8px 0 0;
                                        ">
                                            Tỷ lệ đúng Nghe & Đọc
                                        </p>

                                    </div>
                                </td>

                                <td width="50%">
                                    <div style="
                                        background: #fff5e5;
                                        border-radius: 10px;
                                        padding: 18px;
                                    ">

                                        <strong style="
                                            font-size: 28px;
                                            color: #d97706;
                                        ">
                                            {{ $summary['learned_vocabulary'] }}
                                        </strong>

                                        <p style="
                                            font-size: 13px;
                                            margin: 8px 0 0;
                                        ">
                                            Từ vựng đã nhớ
                                        </p>

                                    </div>
                                </td>
                            </tr>

                        </table>

                        {{-- NHẬN XÉT --}}
                        <p style="
                            font-size: 15px;
                            line-height: 1.7;
                        ">

                            @if (
                                $summary['accuracy'] !== null
                                && $summary['accuracy'] >= 80
                            )

                                Bạn đang có kết quả rất tốt.
                                Hãy tiếp tục duy trì phong độ nhé!

                            @else

                                Hãy duy trì thói quen học tập
                                và từng bước tiến gần hơn
                                đến mục tiêu TOEIC của mình.

                            @endif

                        </p>

                        {{-- NÚT XEM TIẾN ĐỘ --}}
                        <p style="
                            text-align: center;
                            margin: 30px 0;
                        ">

                            <a href="{{ route('phan-tich') }}"
                               style="
                                   display: inline-block;
                                   background: #0076fe;
                                   color: white;
                                   padding: 14px 24px;
                                   border-radius: 8px;
                                   font-weight: bold;
                                   text-decoration: none;
                               ">

                                Xem chi tiết tiến độ

                            </a>

                        </p>

                    </td>
                </tr>

                {{-- FOOTER --}}
                <tr>
                    <td style="
                        padding: 20px;
                        background: #f8faff;
                        text-align: center;
                        font-size: 12px;
                        line-height: 1.7;
                        color: #8491a5;
                    ">

                        Bạn nhận được email này vì đã bật
                        thông báo tổng kết học tập hằng tuần.

                        <p>
                            <a href="{{ route('cai-dat') }}"
                               style="color: #0076fe;">

                                Quản lý cài đặt thông báo

                            </a>
                        </p>

                        StudyPrep - Hệ thống luyện thi TOEIC

                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>
