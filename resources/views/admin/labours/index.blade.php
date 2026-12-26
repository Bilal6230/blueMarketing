@extends('admin.layouts.master')
@section('content')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        :root {
            --bg: #f6f8fb;
            --card: #ffffff;
            --ink: #0f172a;
            --muted: #6b7280;
            --line: #e5e7eb;
            --pri: #2563eb;
            --pri-ink: #ffffff;
            --ok: #16a34a;
            --warn: #f59e0b;
            --err: #ef4444;
            --chip: #eef2ff;
            --chip-ink: #3730a3;
            --shadow: 0 6px 22px rgba(2, 6, 23, .08);
        }

        a {
            color: inherit
        }

        .labour-content-wrapper {
            min-height: auto;
            background: transparent;
        }

        .labour-wrap {
            width: 100%;
            max-width: none;
            margin: 0;
            padding: 0 12px 16px;
            box-sizing: border-box
        }

        .topbar {
            display: flex;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 5px
        }

        .title {
            font-size: 20px;
            font-weight: 700
        }

        .tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px
        }

        .tab {
            appearance: none;
            border: 1px solid var(--line);
            background: #fff;
            color: #111827;
            padding: 6px 12px;
            border-radius: 10px;
            cursor: pointer
        }

        .tab[aria-selected="true"] {
            background: var(--pri);
            border-color: var(--pri);
            color: var(--pri-ink)
        }

        .grid {
            display: grid;
            gap: 16px
        }

        @media(min-width:900px) {
            .grid.cols-2 {
                grid-template-columns: 1fr 1fr
            }
        }

        .labour-page .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: var(--shadow);
            min-height: 565px;
            height: auto;
            overflow: hidden;
        }

        .table-scroll {
            /* max-height: 350px; */
            /* adjust height */
            overflow-y: auto;
            border: 1px solid #ddd;
            /* border-radius: 14px; */
        }

        .max-height {
            max-height: 385px;
            /* adjust height */
            /* border-radius: 14px; */
        }

        .table-scroll::-webkit-scrollbar {
            width: 6px;
        }

        .table-scroll::-webkit-scrollbar-thumb {
            background: #aaa;
            border-radius: 10px;
        }


        .table thead th {
            position: sticky;
            top: 0;
            background: #fff;
            z-index: 10;
        }



        .card .hd {
            padding: 8px 16px;
            border-bottom: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: space-between
        }

        .card .hd b {
            font-size: 16px
        }

        .card .bd {
            padding: 10px
        }


        .row>.col {
            flex: 1 1 200px
        }

        .labour-wrap label,
        .labour-content-wrapper .panel label {
            display: block;
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 6px
        }

        .labour-wrap input:not([type=checkbox]):not([type=radio]),
        .labour-wrap select,
        .labour-content-wrapper .panel input:not([type=checkbox]):not([type=radio]),
        .labour-content-wrapper .panel select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fff
        }

        .labour-wrap .btn:not(.fvc-clear):not(.btn-sm),
        .labour-content-wrapper .panel .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1px solid var(--line);
            background: #fff;
            padding: 10px 14px;
            border-radius: 12px;
            cursor: pointer
        }

        .btn.pri {
            background: var(--pri);
            border-color: var(--pri);
            color: var(--pri-ink)
        }

        .btn.ghost {
            background: transparent
        }

        .btn.ok {
            background: var(--ok);
            border-color: var(--ok);
            color: #fff
        }

        .btn.warn {
            background: var(--warn);
            border-color: var(--warn);
            color: #111
        }

        .btn.err {
            background: var(--err);
            border-color: var(--err);
            color: #fff
        }

        .pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--chip);
            color: var(--chip-ink);
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px
        }

        table {
            width: 100%;
            border-collapse: collapse
        }

        th,
        td {
            border-bottom: 1px solid var(--line);
            padding: 10px 12px;
            text-align: left
        }

        th {
            font-size: 12px;
            text-transform: uppercase;
            color: var(--muted);
            letter-spacing: .04em
        }

        tr:hover td {
            background: #fafafa
        }

        .muted {
            color: var(--muted)
        }

        .right {
            text-align: right
        }

        .chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
            margin-bottom: 10px
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px
        }

        .hid {
            display: none
        }

        .inline {
            display: inline-block
        }

        .small {
            font-size: 12px
        }

        .tag {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 8px;
            background: #f3f4f6;
            color: #111
        }

        /* Attendance board */
        #attnBoardWrapper {
            width: 100%;
            overflow-x: auto;
            overflow-y: hidden;
        }

        .attn {
            display: grid;
            grid-template-columns: 260px 1fr;
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
            background: #fff;
            box-shadow: var(--shadow);
            min-width: max-content;
        }

        .attn .left {
            border-right: 1px solid var(--line);
            max-height: 520px;
            overflow: auto
        }

        .attn .right {
            max-height: 520px;
            overflow: auto
        }

        .attn .left .lab {
            padding: 0.5px 12px;
            border-bottom: 1px solid var(--line);
            display: flex;
            flex-direction: column;
            gap: 2px
        }

        .attn .left .lab .nm {
            font-weight: 600
        }

        .attn .left .lab.active {
            background: #f8fafc
        }

        .days-head {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 153px;
            border-bottom: 1px solid var(--line);
            background: #f8fafc;
            position: sticky;
            top: 0;
            z-index: 1
        }

        .days-head .d {
            padding: 10px 0;
            text-align: center;
            font-size: 12px;
            color: var(--muted)
        }

        /* .rows {
                        display: grid
                    } */

        .row-days {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 153px
        }

        .cell {
            height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-bottom: 1px solid var(--line);
            cursor: pointer
        }

        .cell .ico {
            width: 33px;
            height: 33px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%
        }

        .ico.tick {
            background: #d4f5e6;
            color: #065f46;
            border: 1px solid #d1fae5
        }

        .ico.cross {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fee2e2
        }

        .ico.leave {
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #ffedd5
        }

        .ico.none {
            background: #eaeef5;
            color: #111;
            border: 1px dashed #cbd5e1
        }

        /* Modal */
        .modal {
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, .55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px
        }

        .modal.show {
            display: flex !important
        }

        .modal .panel {
            width: min(720px, 100%);
            background: #fff;
            border-radius: 16px;
            box-shadow: var(--shadow);
            overflow: hidden;
            border: 1px solid var(--line)
        }

        .modal .panel .hd {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border-bottom: 1px solid var(--line)
        }

        .modal .panel .bd {
            padding: 16px
        }

        .modal .panel .ft {
            padding: 14px 16px;
            border-top: 1px solid var(--line);
            display: flex;
            gap: 10px;
            justify-content: flex-end
        }

        .caps {
            text-transform: uppercase;
            letter-spacing: .06em;
            font-size: 12px;
            color: var(--muted)
        }

        .help {
            font-size: 12px;
            color: var(--muted)
        }

        .stat {
            display: flex;
            gap: 10px;
            align-items: center
        }

        .stat b {
            font-size: 18px
        }

        .today {
            background: darkgrey !important;
            color: aliceblue !important;
        }

        .validate-border {
            border: 1px solid red !important;
        }

        .validate-border:focus {
            border: 1px solid red !important;
            box-shadow: none !important;
            /* Bootstrap shadow remove (optional) */
            outline: none !important;
            /* Removes blue outline */
        }

        #createVoucherForm {
            display: inline-block;

        }

        thead {
            /* display: table; */
            width: 100%;
            table-layout: fixed;
            background: #f1f1f1;
            /* optional */
            position: sticky;
            top: 0;
            z-index: 10;
        }


        .btns {
            display: flex;
            width: 100%;
            justify-content: space-between;
        }

        .site-report-actions {
            display: flex;
            justify-content: space-between;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #e74c3c;
            /* red for unpaid */
            transition: .4s;
            border-radius: 34px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked+.slider {
            background-color: #2ecc71;
            /* green for paid */
        }

        input:checked+.slider:before {
            transform: translateX(26px);
        }

        .paid-label {
            margin-left: 8px;
            font-weight: bold;
        }

        .star-rating {
            font-size: 28px;
            cursor: pointer;
            color: #ccc;
        }

        .star-rating .selected {
            color: gold;
        }

        .star-rating span:hover,
        .star-rating span:hover~span {
            color: #ccc !important;
        }

        .star-rating span:hover,
        .star-rating span:hover~span {
            color: gold !important;
        }

        .stars {
            --star-size: 24px;
            --star-color: #ccc;
            --star-fill: gold;
            --percent: calc(var(--rating) / 5 * 100%);

            display: inline-block;
            font-size: var(--star-size);
            font-family: Times;
            line-height: 1;

            background:
                linear-gradient(90deg,
                    var(--star-fill) var(--percent),
                    var(--star-color) var(--percent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .stars::before {
            content: "★★★★★";
        }

        .labour-tooltip {
            cursor: pointer;
        }

        /* Tooltip element */
        #floating-tooltip {
            position: fixed;
            background: #1f2937;
            color: #fff;
            padding: 10px 12px;
            border-radius: 6px;
            font-size: 13px;
            line-height: 1.4;
            max-width: 250px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
            z-index: 99999;
            pointer-events: none;
            display: none;
            white-space: pre-line;
        }


        .ts-dropdown,
        .ts-dropdown.single,
        .ts-dropdown.multi {
            z-index: 99999 !important;
        }

        /* Sometimes needed if a parent creates a stacking context */
        .ts-wrapper {
            position: relative;
            z-index: 99999;
        }

        .cell.disabled {
            /* pointer-events: none;   /* ⛔ stops all clicks */
            /* opacity: 0.5;           optional visual cue */
            */ cursor: not-allowed;
        }

        .cell.disabled::after {
            font-size: 10px;
            color: #999;
        }

        /* #attnLabours,
                            #attnRows {
                                max-height: 45vh;
                                overflow-y: auto;
                            } */
        .scroll-container {
            height: 50vh;
            /* or fixed px */
            overflow-y: auto;
        }


        .day-total {
            font-size: 11px;
            font-weight: 600;
            margin-top: 4px;
            background: #e2e8f0;
            padding: 2px 6px;
            border-radius: 10px;
        }

        .today .day-total {
            background: #22c55e;
            color: #fff;
        }

        .actions {
            white-space: nowrap;
        }

        .icon-btn {
            border: none;
            background: transparent;
            padding: 6px 8px;
            cursor: pointer;
            color: #1b5dc8;
            font-size: 14px;
        }

        .icon-btn:hover {
            color: #2563eb;
        }

        .radio-group label {
            display: block;
            margin-bottom: 6px;
            cursor: pointer;
        }

        @media (max-width: 767.98px) {
            .labour-wrap {
                padding: 0 8px 16px;
            }

            .topbar {
                flex-direction: column;
                align-items: stretch;
            }

            .tabs {
                overflow-x: auto;
                flex-wrap: nowrap;
            }
        }
    .blue-labour-directory{display:flex;flex-direction:column;min-height:0;max-height:calc(100vh - 180px)}
.blue-labour-directory .table-scroll{overflow:auto;min-height:0;flex:1}
.blue-labour-directory th,.blue-labour-directory td{border:1.5px solid #c0cbd8;font-size:14px}
.blue-labour-directory th{position:sticky;top:0;z-index:2;font-size:13px}
.blue-labour-directory tbody tr:nth-child(even){background:#eaf0f6}
.blue-labour-directory .bm-account-footer,.blue-labour-directory .bm-account-footer-left,.blue-labour-directory .bm-account-pages{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.blue-labour-directory .bm-account-footer{justify-content:space-between;padding:8px}
.blue-labour-directory .bm-account-col{float:right;border:0;background:transparent;color:#465b78}
#new-labour-modal .panel,#new-site-modal .panel{width:min(760px,95vw);max-height:90vh;overflow:auto}
.blue-definition-add{margin-left:auto}
#new-labour-modal input.is-invalid,#new-site-modal input.is-invalid,#addLabour input.is-invalid,#sites input.is-invalid,#editLabourModal input.is-invalid,#editSiteModal input.is-invalid{border-color:#dc3545!important}
.blue-labour-directory .bm-account-footer-left{flex-direction:row!important;flex-wrap:nowrap!important}
.blue-labour-directory .bm-account-footer-left select{width:64px!important;min-width:64px!important;padding:3px 6px!important;height:28px!important;border-radius:5px!important}
.blue-labour-directory .bm-account-footer-left .btn{padding:3px 8px!important;font-size:12px!important;border-radius:5px!important}
body .fvc-filter-popover .fvc-choice{display:flex!important;align-items:center!important;gap:8px!important;white-space:normal!important;margin:0!important;padding:4px!important}
body .fvc-filter-popover .fvc-choice input[type=checkbox]{width:14px!important;height:14px!important;min-width:14px!important;flex:0 0 14px!important;padding:0!important;margin:0!important}
body .fvc-filter-popover .fvc-choice span{flex:1;min-width:0;overflow-wrap:anywhere}
body .fvc-filter-popover .fvc-choices-list{overflow-x:hidden!important}
.blue-labour-directory .bm-account-pages .dv-page-btn{border:1px solid #c1d3ea;background:#fff;color:#2563eb;border-radius:4px;padding:4px 9px;font-size:12px}
.blue-labour-directory .bm-account-pages .dv-page-btn.active{background:#2563eb;color:white}
.blue-labour-directory .bm-account-pages .dv-page-btn:disabled{opacity:.45}

/* All five definition dialogs share styling even when moved outside the workspace. */
:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) .panel{width:min(760px,95vw);max-height:90vh;overflow:auto;border-top:3px solid #2563eb;border-radius:10px}
:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) label{display:block;font-size:13px;font-weight:600;color:#263d56;margin:0 0 5px}
:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) input:not([type=hidden]):not([type=checkbox]):not([type=radio]),:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) select{display:block;width:100%;min-width:0;height:38px;border:1px solid #bdcde0;border-radius:5px;padding:6px 10px;font-size:14px;background:white}
:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) .row{row-gap:10px;margin-bottom:10px}
:is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) .is-invalid:not(.ts-wrapper){border-color:#dc3545!important}
body .labour-wrap button.btn.pri,body :is(#new-labour-modal,#new-site-modal,#editLabourModal,#editSiteModal,#changeLabourRateModal) button.btn.pri{background:#2563eb!important;color:#fff!important;border:1px solid #2563eb!important;border-radius:5px;padding:7px 14px}
body .labour-page .blue-labour-directory{height:calc(100dvh - 190px);min-height:0;max-height:none}
.blue-labour-directory .table-scroll{flex:1 1 0;min-height:0;overflow:auto}
.blue-labour-directory .bm-account-footer{flex-shrink:0}

.labour-definition-table{width:100%;border-collapse:collapse}
.labour-definition-table th,.labour-definition-table td{border:1.5px solid #c0cbd8;font-size:14px}
.labour-definition-table th{position:sticky;top:0;z-index:2;font-size:13px;background:#e8f0f8}
.labour-definition-table tbody tr:nth-child(even){background:#eaf0f6}
.labour-definition-table tbody.labour-initial-pending{visibility:hidden}
.labour-definition-table:has(tbody.labour-initial-pending){min-height:240px}
.labour-page :is(#addLabour,#sites) .card{display:flex;flex-direction:column;height:calc(100dvh - 190px);min-height:0;overflow:hidden}
.labour-page :is(#addLabour,#sites) .table-scroll{flex:1 1 0;min-height:0;overflow:auto}

/* Definition tabs use the available viewport, not an independent guessed height. */
body:has(.labour-content-wrapper #addLabour:not(.hid)),body:has(.labour-content-wrapper #sites:not(.hid)){overflow:hidden!important}
body:has(.labour-content-wrapper #addLabour:not(.hid)) .main-content.page-content,body:has(.labour-content-wrapper #sites:not(.hid)) .main-content.page-content,
body:has(.labour-content-wrapper #addLabour:not(.hid)) .labour-content-wrapper,body:has(.labour-content-wrapper #sites:not(.hid)) .labour-content-wrapper{height:auto!important;min-height:0!important;overflow:hidden!important}
.labour-page :is(#addLabour,#sites) .card{height:var(--labour-card-height,calc(100dvh - 240px));min-height:0;max-height:none;margin-bottom:0}
.labour-page :is(#addLabour,#sites) .card>.hd,.labour-page :is(#addLabour,#sites) .bm-account-footer{flex-shrink:0}
.labour-page :is(#addLabour,#sites) .table-scroll{flex:1 1 0;min-height:0;max-height:none;overflow:auto;overscroll-behavior:contain;position:relative}
.labour-definition-table tbody.labour-initial-pending{visibility:hidden}
.labour-page .table-scroll:has(tbody.labour-initial-pending)::after{content:"";position:absolute;top:48px;left:12px;right:12px;height:252px;pointer-events:none;background:repeating-linear-gradient(to bottom,#e8eff7 0 25px,transparent 25px 42px);border-radius:5px}
#attnModal .panel{width:min(800px,94vw);max-height:90vh;overflow:auto}#attnModal .panel .bd{padding:16px}#attnModal label{display:block;font-weight:600;font-size:13px;margin-bottom:4px}#attnModal .form-control{width:100%;height:34px;min-width:0}#attnModal .row{margin-bottom:8px}#attnModal .panel .ft{display:flex;justify-content:flex-end}#attnModal .help{margin-top:8px}
/* Report tabs consume the same measured viewport budget as definition directories. */
body:has(.labour-content-wrapper :is(#siteReport,#personReport,#contractorTab):not(.hid)){overflow:hidden!important}
body:has(.labour-content-wrapper :is(#siteReport,#personReport,#contractorTab):not(.hid)) :is(.main-content.page-content,.labour-content-wrapper){height:auto!important;min-height:0!important;overflow:hidden!important}
body .labour-page :is(#siteReport,#personReport,#contractorTab) .blue-labour-directory{height:var(--labour-card-height,calc(100dvh - 240px));min-height:0;max-height:none;overflow:hidden;margin-bottom:0;border-top:3px solid #2563eb}
.labour-report-body{display:flex;flex-direction:column;flex:1 1 0;min-height:0;overflow:hidden;padding:8px!important;gap:8px}
.labour-report-body>.labour-report-query,.labour-report-body>.site-report-actions,.labour-report-summary{flex:0 0 auto;margin:0!important}
.labour-report-query{align-items:flex-start;row-gap:6px}
.labour-report-query>div{min-width:0}
.labour-report-body .form-control,.labour-report-body .ts-control{height:34px!important;min-height:34px!important;padding:5px 9px!important;border:1px solid #bdcde0!important;border-radius:5px!important;font-size:13px!important;line-height:22px!important}
.labour-report-body .ts-control{display:flex;align-items:center}
.labour-report-body .site-report-actions{display:flex;align-items:center;justify-content:flex-start;flex-wrap:wrap;gap:8px}
.labour-report-body .site-report-voucher-btns{display:flex;align-items:flex-end;gap:8px;margin-left:auto;flex-wrap:wrap}
.labour-report-body #createVoucherForm{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0}
.labour-report-body #createVoucherForm select{width:240px;max-width:100%;margin:0!important}
.labour-report-body .btn-sm{font-size:12px!important;border-radius:5px!important;padding:5px 10px!important;min-height:30px}
.labour-report-body .labour-voucher-list{flex:1 1 0;min-height:75px;max-height:none}
.labour-report-body .labour-report-list{flex:1 1 0;min-height:75px;max-height:none}
.labour-report-body .labour-report-summary:empty{display:none}
.labour-report-body table th{background:#e8f0f8!important;color:#263e5b!important;text-transform:none!important;letter-spacing:normal!important;border-bottom:2px solid #2563eb!important}
.labour-report-body table td{padding:8px 10px!important}
.labour-report-body table{margin:0!important}
.labour-report-toolbar{display:flex;align-items:flex-start;gap:10px;flex-wrap:wrap;flex:0 0 auto;width:100%}
.labour-report-toolbar .labour-report-query{display:flex;align-items:flex-start;gap:8px;flex-wrap:wrap;margin:0!important;flex:1 1 340px;min-width:0}
.labour-report-toolbar .labour-week{flex:1 1 200px;min-width:160px;max-width:100%}
.labour-report-toolbar .btn-sm{min-height:34px;padding:6px 14px!important;white-space:nowrap}
.labour-report-toolbar>label{align-self:flex-start;padding-top:8px}
.labour-report-toolbar #laboursData{display:none}
@media(max-width:767px){.labour-report-toolbar .labour-report-query{flex-basis:100%}}
.labour-report-toolbar .labour-week label{margin:2px 0 0;font-size:12px}
.labour-report-toolbar #createVoucherForm{display:flex;align-items:center;gap:8px;margin:0;flex:1 1 370px;min-width:0}
.labour-report-toolbar #createVoucherForm label{margin:0;white-space:nowrap}
.labour-report-toolbar #createVoucherForm select,.labour-report-toolbar #payroll_contractor_id{flex:1 1 200px;width:0!important;min-width:160px;max-width:none!important;margin:0!important}
.labour-report-directory{display:flex;flex-direction:column;min-height:0;overflow:hidden;flex:1 1 0}
.labour-report-directory>.table-scroll{flex:1 1 0;min-height:0;overflow:auto}
.labour-report-directory>.bm-account-footer{flex:0 0 auto}
#contractorEditor .modal-dialog{width:min(760px,95vw);max-width:760px}
#contractorEditor .panel{width:100%;max-height:90dvh;overflow:hidden}
#contractorEditor .panel form{display:flex;flex-direction:column;min-height:0;max-height:90dvh}
#contractorEditor .modal-body{overflow:auto;min-height:0}
#contractorEditor .modal-header,#contractorEditor .modal-footer{flex-shrink:0}
.labour-report-directory th .bm-account-col.is-filtered,#contractorDirectory th .bm-account-col.is-filtered{background:#d6e8fc;color:#185fc1}
#contractorEditor label{font-weight:600;margin-bottom:4px}
#contractorEditor .row{row-gap:10px}
#contractorEditor .ts-wrapper.is-invalid{border:0!important;background:transparent!important;box-shadow:none!important;padding:0!important}
#contractorEditor .ts-wrapper.is-invalid>.ts-control{border-color:#dc3545!important}
#contractorEditor .ts-wrapper .ts-control>input{border:0!important;background:transparent!important;padding:0!important;box-shadow:none!important;min-height:0!important;height:auto!important}
#contractorEditor .modal-content{overflow:visible!important}
#contractorDirectory th{background:#e8f0f8!important;color:#263e5b!important;text-transform:none!important;letter-spacing:normal!important;border-bottom:2px solid #2563eb!important}
/* Attendance is a seven-day matrix, not a paginated directory. */
body:has(.labour-content-wrapper #attendance:not(.hid)){overflow:hidden!important}
body:has(.labour-content-wrapper #attendance:not(.hid)) :is(.main-content.page-content,.labour-content-wrapper){height:auto!important;min-height:0!important;overflow:hidden!important}
.labour-page #attendance>.card{display:flex;flex-direction:column;height:var(--labour-card-height,calc(100dvh - 240px));min-height:0;max-height:none;margin-bottom:0;border-top:3px solid #2563eb}
#attendance>.card>.bd{display:flex;flex-direction:column;flex:1 1 0;min-height:0;overflow:hidden;gap:8px}
#attendance>.card>.bd>form{flex:0 0 auto}
#attendance #attnBoardWrapper{flex:1 1 0;min-height:0;max-height:none;overflow-x:auto;overflow-y:hidden}
#attendance #attnBoard{width:100%;min-width:980px;height:100%;margin:0;grid-template-columns:260px minmax(0,1fr);border-radius:5px;box-shadow:none}
#attnBoard>.left,#attnBoard>.right{display:flex;flex-direction:column;min-width:0;min-height:0;max-height:none;overflow:hidden}
#attnBoard .days-head{flex:0 0 auto;grid-auto-columns:unset;grid-template-columns:repeat(7,minmax(0,1fr));height:82px;box-sizing:border-box;background:#e8f0f8;border-bottom:2px solid #2563eb}
#attnBoard>.left>.days-head{grid-template-columns:minmax(0,1fr)}
#attnBoard .days-head .d{min-width:0;padding:8px 4px;font-size:13px;font-weight:600;color:#263e5b;border-right:1.5px solid #c0cbd8}
#attnBoard .days-head .today{color:#fff}
#attnBoard .day-total{font-size:11px;white-space:normal}
#attnBoard .scroll-container{flex:1 1 0;height:auto;min-height:0;overflow-y:scroll;overflow-x:hidden;scrollbar-gutter:stable}
#attnBoard .row-days{grid-auto-columns:unset;grid-template-columns:repeat(7,minmax(0,1fr))}
#attnBoard .days-head{padding-right:var(--attn-scrollbar-width,0px)}
#attnBoard .cell,#attnBoard .left .lab{height:46px;min-height:46px;box-sizing:border-box;border-bottom:1.5px solid #c0cbd8}
#attnBoard .cell{border-right:1.5px solid #c0cbd8;gap:3px}
#attnBoard .left .lab{justify-content:center;overflow:hidden;gap:0}
#attnBoard .left .lab>span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#attnBoard .row-days:nth-child(even),#attnBoard .lab:nth-child(even){background:#edf2f8}
#attnBoard .cell:hover{background:#deedff}
#attnBoard .ico{flex-shrink:0}
#floating-tooltip{max-width:min(320px,calc(100vw - 24px));overflow-wrap:anywhere}
#siteVoucherListBody td.site-voucher-status{display:table-cell;vertical-align:middle;text-align:center}
#siteVoucherListBody .site-voucher-badge{display:inline-flex;align-items:center;justify-content:center;padding:4px 10px;border-radius:5px;font-size:12px;font-weight:600;white-space:nowrap;line-height:1.4}
#siteVoucherListBody .site-voucher-badge.is-uncreated{background:#eef1f5;color:#49576a;border:1px solid #c5d2e2}
#siteVoucherListBody .site-voucher-badge.is-created{background:#e4f5eb;color:#17653a;border:1px solid #abd8bc}
#siteVoucherListBody .site-voucher-badge.is-pending{background:#fff4d5;color:#795b12;border:1px solid #edd28b}
</style>

    <div class="content-wrapper labour-content-wrapper">
        <section class="content pt-2 labour-page">
            <div class="container-fluid px-2 px-md-3">
                <div class="wrap labour-wrap">
                    <div class="topbar">
                        <div class="title">Labour Management Module</div>
                        <div class="tabs" role="tablist" aria-label="Pages">
                            @can('read attendance')<button class="tab" data-tab="attendance" aria-selected="false">Attendance</button>@endcan
                            <button class="tab" data-tab="addLabour" aria-selected="true">{{ auth()->user()->can('create labour') ? 'Add Labour' : 'Labour List' }}</button>
                            <button class="tab" data-tab="sites">Site List</button>
                            @can('read attendance')
                            <button class="tab" data-tab="siteReport">Site Voucher</button>
                            <button class="tab" data-tab="personReport">Labour Payment</button>
                            @endcan
                            <button type="button" class="tab" data-tab="contractorTab" aria-selected="false">Contractors</button>
                        </div>
                    </div>
        @php
            use Carbon\Carbon;
            [$start, $end, $weekDays] = loadAttendanceWeek($week ?? now()->format('Y-m-d'));
        @endphp

        <!-- Add Labour -->
        <section id="addLabour" class="page">
            <div class="grid">
                <div class="card">
                    <div class="hd"><b>All Labours</b> <span class="pill"><span
                                id="labCount">{{ $count }}</span>
                            total</span>
                     @can('create labour')<button type="button" class="btn pri blue-definition-add" data-definition-modal="#new-labour-modal">Add Labour</button>@endcan</div>
                    <div class="bd table-scroll">
                        <!-- Dummy labour rows moved to HTML. Javascript will parse these rows on boot. -->
                        <table id="labourTable" class="labour-definition-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Mobile</th>
                                    <th>Designation</th>
                                    <th>Assigned Site</th>
                                    <th class="right">Rate</th>
                                    <th class="right">Advance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="labourTableBody" class="labour-initial-pending">
                                {{-- Dummy data in HTML as requested --}}
                                @include('admin.labours.labour')
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        
@can('create labour')<div class="modal" id="new-labour-modal" aria-hidden="true"><div class="panel"><div class="hd"><b>Add Labour</b><button type="button" class="btn ghost blue-definition-close">✕</button></div><div class="bd"><form action="{{ route('labours.store') }}" method="post" id="addLabourForm">
                            @csrf
                            <div class="row">
                                <label><input type="checkbox" name="assign_existing" value="1" id="assignExistingLabour"> Assign an existing worker by CNIC, name and father name</label>
                            </div>
                            <div class="row">
                                <div class="col"><label>Name</label><input id="labName" name="name"
                                        placeholder="e.g., John Peter" required />
                                    <small class="text-danger error error-name d-none">Name is already exist</small>
                                </div>
                                <div class="col"><label>Father Name</label><input id="fatherName" name="father_name"
                                        placeholder="e.g., John Peter" required />
                                    <small class="text-danger error"></small>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col"><label>Mobile</label><input class="" id="labMobile" name="phone"
                                        placeholder="0300 1234567" />
                                    <small class="text-danger error error-phone d-none">Mobile is already exist</small>
                                </div>
                                <div class="col"><label>Designation</label><input id="labRole" name="role"
                                        placeholder="Mason / Helper" />
                                    <small class="text-danger error"></small>
                                </div>

                            </div>
                            <div class="row">
                                <div class="col"><label>Rate (per 8 hours)</label><input id="labRate" name="daily_wage"
                                        type="number" placeholder="1000" required />
                                    <small class="text-danger error"></small>
                                </div>
                                <div class="col"><label>CNIC</label><input id="cnic" name="cnic"
                                        placeholder="12345-6789012-3" required />
                                    <small class="text-danger error error-cnic d-none">CNIC is already exist</small>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col"><label>Project Site *</label><select name="site_id" required>
                                    <option value="">Select site</option>
                                    @foreach($sites as $site)
                                        @if($site->is_active ?? true)<option value="{{ $site->id }}">{{ $site->site_name }}</option>@endif
                                    @endforeach
                                </select></div>
                            </div>
                            <div class="row" style="margin-top:10px">
                                <button class="btn pri" id="btnAddLabour">Add Labour</button>
                                <span class="help">This worker is assigned only to the selected project and site. Existing global identities can be assigned without changing the original worker record.</span>
                            </div>
                        </form></div></div></div>@endcan
</section>

        <!-- Site List -->
        <section id="sites" class="page hid">
            <div class="grid">
                <div class="card">
                    <div class="hd"><b>Sites</b> <span class="pill"><span id="siteCount">{{ $sitecount }}</span>
                            total</span>
                     @can('create labour')<button type="button" class="btn pri blue-definition-add" data-definition-modal="#new-site-modal">Add Site</button>@endcan</div>
                    <div class="bd table-scroll">
                        <table id="siteTable" class="labour-definition-table">
                            <thead>
                                <tr>
                                    <th>Site Code</th>
                                    <th>Site</th>
                                    <th>Address</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="siteTableBody" class="labour-initial-pending">
                                {{-- Dummy sites in HTML --}}
                                @include('admin.labours.sites')
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        
@can('create labour')<div class="modal" id="new-site-modal" aria-hidden="true"><div class="panel"><div class="hd"><b>Add Site</b><button type="button" class="btn ghost blue-definition-close">✕</button></div><div class="bd"><form action="{{ route('labours.sitestore') }}" method="post" class="addSiteForm">
                            @csrf
                            <div class="row">
                                <div class="col">
                                    <label>Head Accounts</label>
                                    <select class="form-control select2" name="accounts_id" id="accounts_id">
                                        <option value="">Select Head</option>
                                        @foreach ($headaccounts as $head)
                                            <option value="{{ $head->head_accounting_id }}">
                                                {{ $head->headAccounting->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-danger error"></small>
                                    @error('accounts_id')
                                        <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col">
                                    <label>Sub Head Accounts</label>
                                    <select class="form-control select2" name="subaccounts_id" id="subaccounts_id">
                                        <option value="">Select Sub Head</option>
                                    </select>
                                    <small class="text-danger error"></small>
                                    @error('subaccounts_id')
                                        <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="row">
                                <div class="col"><label>Site Name</label><input id="siteName" name="site_name" maxlength="255"
                                        placeholder="e.g., Green Villas" />
                                    <small class="text-danger error"></small>
                                </div>
                                <div class="col"><label>Address</label><input id="siteAddr" name="site_address" maxlength="255"
                                        placeholder="Street, City" />
                                    <small class="text-danger error"></small>
                                </div>
                            </div>
                            <div class="help">A unique project-specific Site Code is assigned automatically when saved.</div>
                            <div class="row" style="margin-top:10px">
                                <button class="btn pri" id="btnAddSite">Add Site</button>
                                <span class="help">Site details are saved for the selected project.</span>
                            </div>
                        </form></div></div></div>@endcan
</section>

        <!-- Site Report -->
        <section id="siteReport" class="page hid">
            <div class="card blue-labour-directory">
                <div class="hd"><b>Site Report</b><span class="caps">filter & total cost</span></div>
                <div class="bd labour-report-body">
                    <div class="labour-report-toolbar">
 <form id="sitePrintForm" data-ajax="off" class="labour-report-query" action="{{ route('labours.print.site.report') }}" method="POST" target="_blank">
 @csrf
 <input type="hidden" id="repSite" name="site_id" value="">
 <div class="labour-week"><input type="week" name="week" id="repFrom" class="form-control" required>
 <input type="hidden" name="start_date" id="repStartDate"><input type="hidden" name="end_date" id="repEndDate">
 <label id="weekLabel" class="fw-bold text-primary"></label></div>
 <button type="button" id="prevWeek" class="btn btn-sm btn-outline-secondary">← Prev</button>
 <button type="button" id="nextWeek" class="btn btn-sm btn-outline-secondary">Next →</button>
 <button type="submit" class="btn btn-sm btn-outline-primary">Print Report</button>
 </form>
 <button type="button" class="btn btn-sm btn-outline-primary" id="reportBtnSiteRun">Report</button>
 @can('create labour')
 <button type="button" class="btn btn-sm btn-primary" id="voucherBtnSiteRun">Run</button>
 <form action="" method="post" id="createVoucherForm">
                                @csrf
                                @include('admin.finance.voucher.typed_posting_fields', ['includePostingDate' => true])
                                <label for="voucher_contractor_id" class="small fw-bold">Contractor (optional)</label>
                                <select name="contractor_id" id="voucher_contractor_id" class="form-control form-control-sm mb-2">
                                    <option value="">Default Labour Party account</option>
                                    @foreach(($contractors ?? collect()) as $contractor)
                                        <option value="{{ $contractor->id }}">{{ $contractor->code }} — {{ $contractor->name }}</option>
                                    @endforeach
                                </select>
                                <input type="hidden" name="attendance_ids" id="attendance_ids" required>
                                <input type="hidden" name="start_date" id="startDateV">
                                <input type="hidden" name="end_date" id="endDateV">
                                <input type="hidden" name="detail" id="detail">
                                <input type="hidden" name="site_id" id="site_id" required>
                                <input type="hidden" name="amount" id="amount" required>
                                <button type="submit" class="btn btn-sm btn-success" id="createVoucher" disabled>Create Voucher</button>
                            </form>
 @endcan
 </div>
 <div id="siteScopeHint" class="small text-muted">Select a single Site from the Site column heading.</div>
 {{-- <div class="chips">
	                        <span class="pill">Total Days: <b id="siteDays">0</b></span>
	                        <span class="pill">Total Overtime Hrs: <b id="siteOt">0</b></span>
	                        <span class="pill">Total Cost: <b id="siteTotal">0</b></span>
	                    </div> --}}
	                    <div class="labour-report-directory labour-voucher-list" id="siteVoucherListBodyDirectory"><div class="table-scroll">
	                        <table id="createdSiteVoucherTable" class="labour-definition-table">
	                            <thead>
	                                <tr>
	                                    <th>Voucher #</th>
	                                    <th>Date</th>
	                                    <th data-filter="choices">Site</th>
	                                    <th class="right" data-sort="numeric">Amount</th>
	                                    <th>Created By</th>
	                                    <th>Status</th>
	                                    <th>Action</th>
	                                </tr>
	                            </thead>
	                            <tbody id="siteVoucherListBody">
	                                @include('admin.labours.site-vouchers', [
	                                    'siteVouchers' => $siteVouchers,
	                                    'siteVouchersNotCreated' => $siteVouchersNotCreated,
	                                    'selectedSite' => null,
	                                ])
	                            </tbody>
	                        </table>
	                    </div></div>
	                    <div class="labour-report-directory labour-report-list" id="siteReportTableBodyDirectory"><div class="table-scroll">
	                        <table id="siteReportTable" class="labour-definition-table">
	                            <thead>
	                                <tr>
                                    <th data-filter="choices">Labour</th>
                                    <th>Mobile</th>
                                    <th>Designation</th>
                                    <th class="right" data-sort="numeric">Rate</th>
                                    <th class="right" data-sort="numeric">Days</th>
                                    <th class="right" data-sort="numeric">Overtime</th>
                                    <th class="right" data-sort="numeric">Amount</th>
                                </tr>
                            </thead>
                            <tbody id="siteReportTableBody">
                            </tbody>
                        </table>
                    </div></div>
                </div>
            </div>
        </section>

        <!-- Person Report -->
        <section id="personReport" class="page hid">
            <div class="card blue-labour-directory">
                <div class="hd"><b>Person Wise Report</b><span class="caps">details & totals</span></div>
                <div class="bd labour-report-body">
                    <div class="labour-report-toolbar">
 <form class="labour-report-query" action="{{ route('labours.print.person.report') }}" method="POST" target="_blank" id="personWiseForm" data-ajax="off">
 @csrf <input type="hidden" id="personQuery" name="search" value="">
 <div class="labour-week"><input type="week" name="week" id="pFrom" class="form-control" value="{{ now()->format('o-\WW') }}" required>
 <input type="hidden" name="start_date" id="pStartDate"><input type="hidden" name="end_date" id="pEndDate">
 <label class="fw-bold text-primary pForm-weekLabel"></label></div><div id="laboursData"></div>
 <button type="button" id="prevWeek_pFrom" class="btn btn-sm btn-outline-secondary">← Prev</button>
 <button type="button" id="nextWeek_pFrom" class="btn btn-sm btn-outline-secondary">Next →</button>
 </form><label for="payroll_contractor_id" class="small fw-bold mb-0">Contractor</label>
 <select id="payroll_contractor_id" class="form-control form-control-sm">
                            <option value="">Default Labour Party</option>
                            @foreach(($contractors ?? collect()) as $contractor)
                                <option value="{{ $contractor->id }}">{{ $contractor->code }} — {{ $contractor->name }}</option>
                            @endforeach
                        </select><button type="button" class="btn btn-sm btn-primary" id="btnPersonRun">Run</button>
 <button type="button" class="btn btn-sm btn-outline-primary" id="btnPersonExport">Print Report</button>
 </div>
 <div id="personHeader" class="row labour-report-summary"></div>
                    {{-- <div style="margin-top:14px" class="help">On first load, all labours are listed below. Use search to
                        pick someone.</div> --}}
                    <div class="labour-report-directory labour-report-list" id="personAllBodyDirectory"><div class="table-scroll">
                        <table id="personAll" class="labour-definition-table">
                            <thead>
                                <tr>
                                    <th data-filter="choices">Name</th>
                                    <th data-filter="text">Mobile</th>
                                    <th>Designation</th>
                                    <th data-sort="numeric">Rate</th>
                                    <th data-sort="numeric">Days</th>
                                    <th data-sort="numeric">Over Time</th>
                                    {{-- <th>status</th> --}}
                                    <th data-sort="numeric">Ratings</th>
                                    <th data-sort="numeric">Amount</th>
                                    <th data-sort="numeric">Over All Balance</th>
                                    <th data-filter="none">Payments</th>
                                </tr>
                            </thead>
                            <tbody id="personAllBody">
                                {{-- @include('admin.labours.person-wise-report') --}}
                                {{-- personAll will be
                                populated from labour table on boot --}}
                            </tbody>
                        </table>
                    </div></div>
                </div>
            </div>
        </section>

        <section id="contractorTab" class="page hid">
 <div class="card blue-labour-directory" id="contractorDirectory">
 <div class="hd"><b>Contractors</b>@can('create labour')<button type="button" class="btn btn-sm btn-primary" id="addContractor">Add Contractor</button>@endcan</div>
 <div class="table-scroll"><table class="labour-definition-table"><thead><tr>
 <th data-filter="text">Code</th><th data-filter="choices">Name</th><th data-filter="text">Contact</th><th data-filter="choices">Ledger account</th><th data-filter="choices">Status</th><th data-filter="none">Action</th>
 </tr></thead><tbody id="contractorBody"></tbody></table></div></div>
 </section>
 <div class="modal fade fvc-modern-modal" id="contractorEditor" tabindex="-1" role="dialog" aria-labelledby="contractorEditorTitle"><div class="modal-dialog modal-lg modal-dialog-centered" role="document"><div class="modal-content panel">
 <form id="contractorForm" novalidate data-ajax="off">@csrf
 <div class="modal-header"><h5 class="modal-title" id="contractorEditorTitle">Add Contractor</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
 <div class="modal-body"><div class="row">
 <div class="col-md-4"><label>Code</label><input name="code" class="form-control" maxlength="40" required></div>
 <div class="col-md-8"><label>Name</label><input name="name" class="form-control" maxlength="160" required></div>
 <div class="col-md-4"><label>Phone</label><input name="phone" class="form-control" maxlength="50"></div>
 <div class="col-md-8"><label>Ledger account</label><select name="project_head_subhead_id" class="form-control" required></select></div>
 <div class="col-12"><label>Address</label><textarea name="address" class="form-control" maxlength="5000" rows="3"></textarea></div>
 </div></div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-sm btn-primary">Save</button></div>
 </form></div></div></div>
        <!-- Attendance -->
        @can('read attendance')
        <section id="attendance" class="page hid">
            <div class="card">
                <div class="hd"><b>Attendance</b><span class="caps">mark daily hours & overtime</span></div>
                <div class="bd">
                    <form class="row" action="{{ route('labours.print.attendance.report') }}" method="POST"
                        target="_blank">
                        @csrf
                        <div class="col-3">
                            <select id="attnSiteFilter" name="site_id" class="js-tomselect">
                                <option value="">All Sites</option>
                                @foreach ($sites as $site)
                                    @if ($site->is_active ?? true)
                                        <option value="{{ $site->id }}">{{ $site->site_name }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div class="col-9 align-items-center">
                            <div class="row">
                                <div class="col-4">
                                    <input id="attnSearch" name="search" class="form-control"
                                        placeholder="Search by name or mobile">
                                </div>

                                <div class="col-4">
                                    <input type="week" id="attnWeek" name="week" class="form-control"
                                        value="{{ now()->format('o-\WW') }}">

                                    <input type="hidden" name="start_date" id="attStartDate">
                                    <input type="hidden" name="end_date" id="attEndDate">

                                    <label id="lab-weekLabel" class="fw-bold text-primary"
                                        style="font-size:14px"></label>
                                </div>

                                <div class="col-4 text-end">
                                    <button type="button" id="btnAttnPrev" class="btn btn-sm btn-outline-secondary">←
                                        Prev</button>

                                    <button type="button" id="btnAttnNext" class="btn btn-sm btn-outline-secondary">Next
                                        →</button>

                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                        Print Report
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>


                    {{-- <input type="week" id="repFrom" class="col-6 form-control"
                            value="{{ now()->format('o-\WW') }}" /> --}}
                    <div class="max-height" id="attnBoardWrapper">
                        @include('admin.labours.attn-board')
                    </div>
                    {{-- <div class="help" style="margin-top:10px">Legend: <span class="ico tick">✓</span> Present · <span
                            class="ico cross">✕</span> Absent · <span class="ico leave">L</span> Leave · <span
                            class="ico none">-</span> Not marked — <b>click any square</b> to mark or edit.</div> --}}
                </div>
            </div>
        </section>
        @endcan
                </div>
            </div>
        </section>
    </div>

    <!-- Attendance Modal -->
    @can('create attendance')
    <div class="modal" id="attnModal" aria-hidden="true">
        <div class="panel">
            <div class="hd"><b>Mark Attendance</b><button type="button" class="btn btn-sm btn-outline-secondary" id="btnCloseModal">✕</button></div>
            <form action="{{ route('labours.attendance') }}" method="post" id="addAttendanceForm" novalidate data-ajax="off">
                @csrf
                <div class="bd">
                    <div class="row">
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Date</label>
                            <input class="form-control" id="mDate" name="date" readonly />
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Labour</label>
                            <input id="mLabourid" hidden name="labour_id" readonly />
                            <input class="form-control" id="mLabour" disabled />
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Status</label>
                            <select class="form-control" id="mStatus" name="status" required>
                                <option value="present">Present</option>
                                <option value="absent">Absent</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Site</label>
                            <select class="form-control" id="mSite" name="site_id" required>
                                <option value="">Select site</option>
                                @foreach ($sites as $site)
                                    @if ($site->is_active ?? true)
                                        <option value="{{ $site->id }}">{{ $site->site_name }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Designation</label>
                            <input class="form-control" id="mRole" disabled name="role" />
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Rate (per 8h)</label>
                            <input class="form-control" id="mRate" type="number" name="rate" required min="0" step="any" />
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Shift</label>
                            <select class="form-control" id="mHours" name="hours" required>
                                <option value="8">Full Day</option>
                                <option value="4">Half Day</option>
                            </select>
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Overtime (hrs)</label>
                            <input class="form-control" id="mOT" type="number" min="0" max="12" value="0"
                                name="ot_hours" />
                        </div>
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Amount (auto)</label>
                            <input class="form-control" id="mAmount" disabled name="amount" />
                        </div>
                    </div>

                    <!-- ⭐ NEW RATING FIELD -->
                    <div class="row">
                        <div class="col-md-4 col-12 form-group mb-2">
                            <label>Rating</label>
                            <div class="star-rating">
                                <span data-value="1">★</span>
                                <span data-value="2">★</span>
                                <span data-value="3">★</span>
                                <span data-value="4">★</span>
                                <span data-value="5">★</span>
                            </div>
                            <input type="hidden" name="ratings" id="mRating" value="3"> <!-- default 3 -->
                        </div>
                    </div>


                    <div class="help">Amount = (Rate/8) x (Hours + Overtime). Base day is 8 hours.</div>
                </div>

                <div class="ft">
                    <button class="btn ok" id="btnSaveAttn">Save</button>
                </div>
            </form>


        </div>
    </div>
    @endcan
    <!-- Edit Labour Modal -->
    @can('update labour')
    <div class="modal" id="editLabourModal" aria-hidden="true">
        <div class="panel">
            <div class="hd"><b>Edit Labour</b><button class=" btn ghost" id="editBtnCloseModal">✕</button></div>
            <form action="{{ route('labours.update', 1) }}" method="post" id="editLabourForm" style="padding: 20px;">
                @csrf
                @method('PUT')
                <div class="row">
                    <div class="col"><label>Name</label><input id="editlabName" name="name"
                            placeholder="e.g., John Peter" required />
                        {{-- <small class="text-danger error error-name d-none">Name is already exist</small> --}}
                    </div>
                    <div class="col"><label>Father Name</label><input id="editfatherName" name="father_name"
                            placeholder="e.g., John Peter" required />
                        {{-- <small class="text-danger error"></small> --}}
                    </div>
                </div>
                <div class="row">
                    <div class="col"><label>Mobile</label><input class="" id="editlabMobile" name="phone"
                            placeholder="0300 1234567" required />
                        {{-- <small class="text-danger error error-phone d-none">Mobile is already exist</small> --}}
                    </div>
                    <div class="col"><label>Designation</label><input id="editlabRole" name="role"
                            placeholder="Mason / Helper" required />
                        {{-- <small class="text-danger error"></small> --}}
                    </div>

                </div>
                <div class="row">
                    <div class="col"><label>Rate (per 8 hours)</label><input id="editlabRate" name="daily_wage"
                            type="number" placeholder="1000" required />
                        {{-- <small class="text-danger error"></small> --}}
                    </div>
                    <div class="col"><label>CNIC</label><input id="editcnic" name="cnic"
                            placeholder="12345-6789012-3" required />
                        {{-- <small class="text-danger error error-cnic d-none">CNIC is already exist</small> --}}
                    </div>
                </div>
                <div class="row">
                    <div class="col"><label>Project Site *</label><select id="editLabourSite" name="site_id" required>
                        <option value="">Select site</option>
                        @foreach($sites as $site)
                            @if($site->is_active ?? true)<option value="{{ $site->id }}">{{ $site->site_name }}</option>@endif
                        @endforeach
                    </select></div>
                    <div class="col"><label>Advance</label><input id="editlabadvance" name="advance" type="number"
                            placeholder="1000" />
                        {{-- <small class="text-danger error"></small> --}}
                    </div>
                </div>
                <div class="row" style="margin-top:10px">
                    <button class="btn pri" id="editBtnAddLabour">Update Labour</button>
                    <span class="help">Changes site assignment for the selected project; attendance history remains unchanged.</span>
                </div>
            </form>
        </div>
    </div>
    <!-- Edit Labour Modal -->
    <div class="modal" id="changeLabourRateModal" aria-hidden="true">
        <div class="panel">
            <div class="hd">
                <b>Change Labour Rate</b>
                <button class="btn ghost" id="editRateCloseModal">✕</button>
            </div>

            <form action="{{ route('labours.updateRate') }}" method="post" id="editLabourRateForm"
                style="padding: 20px;">

                @csrf

                <!-- hidden labour id -->
                <input type="hidden" name="labour_id" id="editLabourId">

                <div class="row">
                    <div class="col">
                        <label>Labour Name</label>
                        <input id="editName" readonly />
                    </div>

                    <div class="col">
                        <label>Current Rate</label>
                        <input id="currentLabRate" readonly />
                    </div>
                </div>

                <div class="row">
                    <div class="col">
                        <label>New Rate (per 8 hours)</label>
                        <input id="editRate" name="daily_wage" type="number" placeholder="1000" required />
                    </div>
                </div>

                <!-- RATE APPLICABLE DATE -->
                <div class="row">
                    <div class="col">
                        <label>Apply Rate From Date</label>
                        <input type="text" id="applyFromDate" name="apply_from_date" placeholder="Select date"
                            required autocomplete="off" />
                        <small style="opacity:.7">
                            You can select today or any previous date. Future dates are disabled.
                        </small>
                    </div>
                </div>

                <div class="row" style="margin-top: 15px">
                    <button type="submit" class="btn pri">
                        Update Rate
                    </button>
                </div>

            </form>
        </div>
    </div>

    @endcan
    <!-- Edit Site Modal -->
    @can('create labour')
    <div class="modal" id="editSiteModal" aria-hidden="true">
        <div class="panel">
            <div class="hd"><b>Edit Site</b><button class=" btn ghost" id="editSiteBtnCloseModal">✕</button></div>
            <form action="{{ route('labours.sitestore') }}" method="post" class="addSiteForm" style="padding: 20px;">
                @csrf
                <div class="row">
                    <div class="col">
                        <input type="hidden" name="site_id" id="edit_site_id">
                        <label>Head Accounts</label>
                        <select class="form-control select2" name="accounts_id" id="edit_accounts_id">
                            <option value="">Select Head</option>
                            @foreach ($headaccounts as $head)
                                <option value="{{ $head->head_accounting_id }}">
                                    {{ $head->headAccounting->name }}
                                </option>
                            @endforeach
                        </select>
                        <small class="text-danger error"></small>
                        @error('accounts_id')
                            <div class="text-danger">{{ $message }}
                            </div>
                        @enderror
                    </div>
                    <div class="col">
                        <label>Sub Head Accounts</label>
                        <select class="form-control select2" name="subaccounts_id" id="edit_subaccounts_id">
                            <option value="">Select Sub Head</option>
                        </select>
                        <small class="text-danger error"></small>
                        @error('subaccounts_id')
                            <div class="text-danger">{{ $message }}
                            </div>
                        @enderror
                    </div>
                </div>
                <div class="row">
                    <div class="col"><label>Site Code</label><input id="editSiteCode" readonly /></div>
                    <div class="col"><label>Status</label>
                        <select id="editSiteStatus" name="is_active">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                    <div class="col"><label>Status change reason</label><input id="editSiteStatusReason" name="status_reason" maxlength="500" /></div>
                </div>
                <div class="row">
                    <div class="col"><label>Site Name</label><input id="editSiteName" name="site_name" maxlength="255"
                            placeholder="e.g., Green Villas" />
                        <small class="text-danger error"></small>
                    </div>
                    <div class="col"><label>Address</label><input id="editSiteAddr" name="site_address" maxlength="255"
                            placeholder="Street, City" />
                        <small class="text-danger error"></small>
                    </div>
                </div>
                <div class="row" style="margin-top:10px">
                    <button class="btn pri" id="btnUpdateSite">Update Site</button>
                    <span class="help">Site details are saved for the selected project.</span>
                </div>
            </form>
        </div>
    </div>

    @endcan
    {{-- In-memory attendance records stored as JSON in DOM for demo. Initially empty (seeded below by JS). --}}
    <script type="application/json" id="initial-attendance">[]</script>
@endsection

@section('js')
<noscript><style>.labour-definition-table tbody.labour-initial-pending{visibility:visible}</style></noscript>
<script src="{{ asset('js/blue-multi-directory.js') }}?v=4"></script>
    
    <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

    <script>
        $(document).ready(function() {
            $("#applyFromDate").datepicker({
                dateFormat: "yy-mm-dd", // Laravel friendly
                maxDate: 0,             // 🚫 Disable future dates
                changeMonth: true,
                changeYear: true,
                yearRange: "2000:+0"    // adjust if needed
            });
            @php
                $labourSiteChoices = $sites->filter(fn($site) => $site->is_active ?? true)->map(fn($site) => ['id' => $site->id, 'name' => $site->site_name])->values();
            @endphp
            const siteChoices = @json($labourSiteChoices);
            let siteReportDirectory,siteDetailDirectory,personDirectory,contractorDirectory;
            let siteRequest,detailRequest,personRequest,contractorRequest,siteGeneration=0,personGeneration=0,personLoaded=false,personPaymentBusy=false,contractorLoaded=false;
            let repSiteSelect1 = new TomSelect('#attnSiteFilter', {
                create: false,
                allowEmptyOption: true,
                placeholder: 'All Sites',
                maxOptions: 500,
                onInitialize() {
                    this.clear(); // default to "All Sites"
                }
            });

            // function getWeekDates(year, week) {
            //     const simple = new Date(year, 0, 1 + (week - 1) * 7);
            //     const dow = simple.getDay();
            //     const ISOweekStart = simple;

            //     if (dow <= 4)
            //         ISOweekStart.setDate(simple.getDate() - simple.getDay() + 1);
            //     else
            //         ISOweekStart.setDate(simple.getDate() + 8 - simple.getDay());

            //     const start = new Date(ISOweekStart);
            //     const end = new Date(ISOweekStart);
            //     end.setDate(start.getDate() + 6);

            //     return {
            //         start,
            //         end
            //     };
            // }

            function formatYMD(date) {
                const y = date.getFullYear();
                const m = String(date.getMonth() + 1).padStart(2, '0');
                const d = String(date.getDate()).padStart(2, '0');
                return `${y}-${m}-${d}`;
            }

            function updateWeekLabel(value) {
                if (!value) return;

                const [year, week] = value.split('-W');
                const {
                    start,
                    end
                } = getWeekDates(parseInt(year), parseInt(week));

                const options = {
                    day: '2-digit',
                    month: 'short'
                };
                $('#repStartDate').val(formatYMD(start));
                $('#repEndDate').val(formatYMD(end));

                const startText = start.toLocaleDateString('en-GB', options);
                const endText = end.toLocaleDateString('en-GB', options);
                $('#weekLabel').text(
                    `Week ${week}, ${year} (${startText} – ${endText})`
                );
            }

            function updateWeekLabel_pForm(value) {
                if (!value) return;

                const [year, week] = value.split('-W');
                const {
                    start,
                    end
                } = getWeekDates(parseInt(year), parseInt(week));

                const options = {
                    day: '2-digit',
                    month: 'short'
                };
                $('#pStartDate').val(formatYMD(start));
                $('#pEndDate').val(formatYMD(end));

                const startText = start.toLocaleDateString('en-GB', options);
                const endText = end.toLocaleDateString('en-GB', options);
                $('.pForm-weekLabel').text(
                    `Week ${week}, ${year} (${startText} – ${endText})`
                );
            }

            function updateWeekLabel_lab(value) {
                if (!value) return;

                const [year, week] = value.split('-W');
                const {
                    start,
                    end
                } = getWeekDates(parseInt(year), parseInt(week));

                const options = {
                    day: '2-digit',
                    month: 'short'
                };
                $('#attStartDate').val(formatYMD(start));
                $('#attEndDate').val(formatYMD(end));
                const startText = start.toLocaleDateString('en-GB', options);
                const endText = end.toLocaleDateString('en-GB', options);
                $('#lab-weekLabel').text(
                    `Week ${week}, ${year} (${startText} – ${endText})`
                );
            }

            function getFridayWeekInfo(date = new Date()) {
                const d = new Date(date);
                d.setHours(0, 0, 0, 0);

                // 0=Sun ... 5=Fri ... 6=Sat
                const day = d.getDay();

                // How many days to go back to Friday
                const diffToFriday = (day >= 5) ? day - 5 : day + 2;

                const weekStart = new Date(d);
                weekStart.setDate(d.getDate() - diffToFriday);

                const yearStart = new Date(weekStart.getFullYear(), 0, 1);
                yearStart.setHours(0, 0, 0, 0);

                const weekNumber = Math.floor(
                    (weekStart - yearStart) / (7 * 86400000)
                ) + 1;

                return {
                    year: weekStart.getFullYear(),
                    week: weekNumber
                };
            }

            function getWeekDates(year, week) {
                const yearStart = new Date(year, 0, 1);
                yearStart.setHours(0, 0, 0, 0);

                // Move to first Friday of the year
                const firstFriday = new Date(yearStart);
                const day = firstFriday.getDay(); // 0–6
                const offset = (day <= 5) ? 5 - day : 12 - day;
                firstFriday.setDate(firstFriday.getDate() + offset);

                // Calculate week start
                const start = new Date(firstFriday);
                start.setDate(firstFriday.getDate() + (week - 1) * 7);

                // Week ends on Thursday
                const end = new Date(start);
                end.setDate(start.getDate() + 6);

                return {
                    start,
                    end
                };
            }

            const weekInput = $('#repFrom');
            const weekInput_pFrom = $('#pFrom');
            const weekInput_labFrom = $('#attnWeek');

            const {
                year,
                week
            } = getFridayWeekInfo();

            const currentWeek = `${year}-W${week.toString().padStart(2, '0')}`;

            weekInput.val(currentWeek).attr('value', currentWeek);
            weekInput_pFrom.val(currentWeek).attr('value', currentWeek);
            weekInput_labFrom.val(currentWeek).attr('value', currentWeek);

            updateWeekLabel(currentWeek);
            updateWeekLabel_pForm(currentWeek);
            updateWeekLabel_lab(currentWeek);


            weekInput.on('change', function() {
                updateWeekLabel(this.value);
            });
            weekInput_pFrom.on('change', function() {
                updateWeekLabel_pForm(this.value);
            });
            weekInput_labFrom.on('change', function() {
                updateWeekLabel_lab(this.value);
            });

            function changeWeekSite(step) {
                let value = weekInput.val();
                if (!value) return;

                let [year, week] = value.split('-W');
                year = parseInt(year);
                week = parseInt(week) + step;

                if (week < 1) {
                    week = 52;
                    year--;
                } else if (week > 52) {
                    week = 1;
                    year++;
                }

                const newValue = `${year}-W${week.toString().padStart(2, '0')}`;
                weekInput.val(newValue).trigger('change');
            }

            function changeWeekSite_pForm(step) {
                let value = weekInput_pFrom.val();
                if (!value) return;

                let [year, week] = value.split('-W');
                year = parseInt(year);
                week = parseInt(week) + step;

                if (week < 1) {
                    week = 52;
                    year--;
                } else if (week > 52) {
                    week = 1;
                    year++;
                }

                const newValue = `${year}-W${week.toString().padStart(2, '0')}`;
                weekInput_pFrom.val(newValue).trigger('change');
            }

            function changeWeekSite_lab(step) {
                let value = weekInput_labFrom.val();
                if (!value) return;

                let [year, week] = value.split('-W');
                year = parseInt(year);
                week = parseInt(week) + step;

                if (week < 1) {
                    week = 52;
                    year--;
                } else if (week > 52) {
                    week = 1;
                    year++;
                }

                const newValue = `${year}-W${week.toString().padStart(2, '0')}`;
                weekInput_labFrom.val(newValue).trigger('change');
            }

            $('#prevWeek').on('click', () => changeWeekSite(-1));
            $('#nextWeek').on('click', () => changeWeekSite(1));
            $('#prevWeek_pFrom').on('click', () => changeWeekSite_pForm(-1));
            $('#nextWeek_pFrom').on('click', () => changeWeekSite_pForm(1));
            $('#btnAttnPrev').on('click', () => changeWeekSite_lab(-1));
            $('#btnAttnNext').on('click', () => changeWeekSite_lab(1));


            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            $(document).on('click', '.star-rating span', function() {
                let rating = $(this).data('value');

                // Update hidden input
                $('#mRating').val(rating);

                // Update colors
                $('.star-rating span').removeClass('selected');
                $('.star-rating span').each(function() {
                    if ($(this).data('value') <= rating) {
                        $(this).addClass('selected');
                    }
                });
            });

            function fitLabourDefinition(){
                const $card=$('.labour-page #addLabour:not(.hid) .card,.labour-page #sites:not(.hid) .card,.labour-page #siteReport:not(.hid) .card,.labour-page #personReport:not(.hid) .card,.labour-page #contractorTab:not(.hid) .card,.labour-page #attendance:not(.hid) .card').first();
                if(!$card.length)return;
                const footer=$('.main-footer').outerHeight()||38, bottom=parseFloat($('.labour-wrap').css('padding-bottom'))||0;
                const top=$card.offset().top-$(window).scrollTop();
                $card.css('--labour-card-height',Math.max(160,$(window).height()-top-footer-bottom-12)+'px');
            }
            $(window).on('resize.labourDefinition',fitLabourDefinition);
            $('.labour-wrap .tab[data-tab]').on('click', function() {
                // Remove active state from all tabs
                $('.labour-wrap .tab[data-tab]').attr('aria-selected', 'false');
                // Hide all pages
                $('.labour-wrap .page').addClass('hid');

                // Get the tab target (from data-tab)
                const target = $(this).data('tab');

                // Set clicked tab as active
                $(this).attr('aria-selected', 'true');
                // Show the target section
                $('#' + target).removeClass('hid');
                if(target==='contractorTab'&&contractorDirectory&&!contractorLoaded)loadContractors();
                fitLabourDefinition();requestAnimationFrame(function(){fitLabourDefinition();if(target==='attendance')initAttendanceScrollSync();});
            });
            // Definition shortcuts open the correct existing Labour page.
            const definitionTab = new URLSearchParams(window.location.search).get('definition');


	            function debounce(func, delay) {
	                let timer;
	                return function() {
	                    clearTimeout(timer);
	                    timer = setTimeout(() => func.apply(this, arguments), delay);
	                };
	            }

	            function resetSiteVoucherForm() {
	                $('#site_id').val('');
	                $('#attendance_ids').val('');
	                $('#detail').val('');
	                $('#amount').val('');
	                $('#startDateV').val('');
	                $('#endDateV').val('');
	            }

	            function freshTable(html){return $('<table>').append($('<tbody>').html(html||''));}
            function resetSiteContext(){
                siteGeneration++;if(detailRequest)detailRequest.abort();
                resetSiteVoucherForm();$('#createVoucher').prop('disabled',true);
                if(siteDetailDirectory)siteDetailDirectory.replace(freshTable(''));
            }
            function syncSiteScope(list,filters){
                const norm=v=>String(v??'').trim().replace(/\s+/g,' ');
                // Default all-selected checkboxes have no explicit filter.
                // Use the single visible site only when its master identity is unambiguous.
                const names=Array.isArray(filters[2])?filters[2].map(norm):
                    Array.from(new Set(list.map(row=>norm($(row).children('td').eq(2).text())).filter(Boolean)));
                const matches=names.length===1?siteChoices.filter(x=>norm(x.name)===names[0]):[];
                const id=matches.length===1?String(matches[0].id):'';
                if(String($('#repSite').val()||'')!==id){$('#repSite').val(id);resetSiteContext();}
                $('#siteScopeHint').text(id?'Selected site: '+matches[0].name:'Select one active Site in the Site column heading to run or print a report.');
            }
            function loadSiteVouchers(){
                if(!siteReportDirectory)return;
                if(siteRequest)siteRequest.abort();
                const $body=$('#siteVoucherListBody'),stop=$.blueTableSkeleton.begin($body,{rows:10,directory:true});
                siteRequest=$.ajax({url:"{{ route('labours.site.vouchers') }}",type:'GET',data:{start_date:$('#repStartDate').val(),end_date:$('#repEndDate').val()}})
                .done(res=>{if(res.success)siteReportDirectory.replace(freshTable(res.view));else $.blueUiFeedback.notify('error','Unable to load vouchers.');})
                .fail((xhr,status)=>{if(status!=='abort')$.blueUiFeedback.failure($(),xhr,'Unable to load vouchers.');}).always(stop);
            }
            $('#repFrom').on('change',function(){resetSiteContext();loadSiteVouchers();});
            $('#sitePrintForm').on('submit',function(e){if(!$('#repSite').val()){e.preventDefault();$.blueUiFeedback.notify('warning','Select one active Site in the Site column heading.');}});
            $('#createVoucherForm').attr({'novalidate':'novalidate','data-ajax':'off'}).on('submit',function(e){
                e.preventDefault();e.stopImmediatePropagation();
                const $form=$(this),$button=$('#createVoucher');
                if($form.data('busy'))return;
                if(!$('#repSite').val()||String($('#site_id').val())!==String($('#repSite').val())||!$('#attendance_ids').val()||$('#startDateV').val()!==$('#repStartDate').val()||$('#endDateV').val()!==$('#repEndDate').val()){
                    $.blueUiFeedback.notify('warning','Select a single site and run the voucher report first.');return;
                }
                const generation=siteGeneration;
                if(!$.blueUiFeedback.validate($form))return;
                $form.data('busy',true);$button.prop('disabled',true);
                function finish(){$form.removeData('busy');$button.prop('disabled',!$('#attendance_ids').val());}
                $.blueUiFeedback.confirm({title:'Create voucher',text:'Create voucher for the selected site and week?',confirmText:'Create'}).then(ok=>{
                    if(!ok||generation!==siteGeneration){finish();return;}
                    if(window.syncOriginalPostingForm)window.syncOriginalPostingForm($form[0]);
                    $.ajax({url:"{{ route('labours.create.voucher') }}",type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
                    .done(res=>{if(!res.success){$.blueUiFeedback.notify('error',res.message||'Unable to create voucher.');return;}resetSiteContext();loadSiteVouchers();$.blueUiFeedback.notify('success','Voucher created successfully.');})
                    .fail(xhr=>$.blueUiFeedback.failure($form,xhr,'Unable to create voucher.')).always(finish);
                },finish);
            });
            $('#assignExistingLabour').on('change', function() {
                const existing=this.checked;
                $('#labRate').prop('required',!existing);
                $('#labRate,#labMobile,#labRole').prop('disabled',existing);
                $('#cnic,#labMobile').removeClass('validate-border');
                $('.error-cnic,.error-phone').addClass('d-none');
                $('#btnAddLabour').prop('disabled',false);
            });
            $('#labMobile, #cnic').on('keyup', debounce(function() {
                if ($('#assignExistingLabour').is(':checked') || !$(this).val()) return;
                let formData = new FormData();
                let $this = $(this);
                let name = $this.attr('name'), checkedValue=$this.val();
                formData.append(name, checkedValue);
                formData.append('_token', '{{ csrf_token() }}'); // REQUIRED

                $.ajax({
                    url: "{{ route('labours.check.validate') }}",
                    type: "POST",
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        if ($('#assignExistingLabour').is(':checked') || $this.val()!==checkedValue) return;
                        if (res.exists == true) {
                            $this.addClass('validate-border');
                            $('.error-' + name).removeClass('d-none');
                            $('#btnAddLabour').prop('disabled', true);
                        } else {
                            $('.error-' + name).addClass('d-none');
                            $this.removeClass('validate-border');
                            $('#btnAddLabour').prop('disabled', $('#addLabourForm .validate-border').length > 0);
                        }
                    },
                    error: function(xhr) {
                        console.log(xhr.responseText);
                    }
                });

            }, 500));



            // Initialize first tab (optional safety)
            $('.labour-wrap .tab[data-tab="'+(['sites','addLabour'].includes(definitionTab)?definitionTab:($('.labour-wrap .tab[aria-selected="true"]').data('tab')||'addLabour'))+'"]').trigger('click');
            $(document).on('click', '.cell', function(e) {

                if ($(this).hasClass('disabled')) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    return false;
                }
                console.log('hello');
                let data = $(this).attr('data-user');
                if (!data) return; // safety

                let obj;

                try {
                    obj = JSON.parse(data);
                } catch (e) {
                    console.error("Invalid JSON data-user:", data);
                    return;
                }

                // Determine site from existing attendance, current assignment or site filter.
                let site = obj.site && obj.site != "" ?
                    obj.site :
                    ($('#attnSiteFilter').val() || '');

                // Fill modal fields
                $('#mLabourid').val(obj.id);
                $('#mDate').val(obj.date);
                $('#mLabour').val(obj.name);
                $('#mStatus').val(obj.status);
                $('#mSite').val(site);
                $('#mRole').val(obj.role);
                $('#mRate').val(obj.rate);
                $('#mHours').val(parseFloat(obj.hours) || 0);
                $('#mOT').val(obj.ot || 0);
                $('#mAmount').val(obj.amount || obj.rate);

                // Show modal
                $('#attnModal').modal('show');
            });

            $('#btnCloseModal').on('click', function() {
                $('#attnModal').modal('hide');
            });
            $('#editBtnCloseModal').on('click', function() {
                $('#editLabourModal').modal('hide');
            });
            $('#editRateCloseModal').on('click', function() {
                $('#changeLabourRateModal').modal('hide');
            });
            $('#editSiteBtnCloseModal').on('click', function() {
                $('#editSiteModal').modal('hide');
            });
            $(document).on('change', '#mHours', function() {
                let hours = $(this).val();
                let ot = $('#mOT').val();
                hours = parseFloat(hours) + parseFloat(ot);
                let rate = $('#mRate').val();
                let perHour = rate / 8;
                let amount = hours * perHour;
                $('#mAmount').val(amount);
            })
            $(document).on('input', '#mOT', function() {
                let hours = $(this).val();
                let ot = $('#mHours').val();
                hours = parseFloat(hours) + parseFloat(ot);
                let rate = $('#mRate').val();
                let perHour = rate / 8;
                let amount = hours * perHour;
                $('#mAmount').val(amount);
            })
            $(document).on('click', '.editLabourBtn', function() {

                let labour = $(this).attr('labourData');
                labour = JSON.parse(labour);

                // Fill fields
                $('#editlabName').val(labour.name);
                $('#editfatherName').val(labour.father_name);
                $('#editlabMobile').val(labour.phone);
                $('#editlabRole').val(labour.role);
                $('#editlabRate').val(labour.daily_wage);
                $('#editcnic').val(labour.cnic);
                $('#editlabadvance').val(labour.advance);
                $('#editLabourSite').val($(this).attr('data-assigned-site') || '');

                // Dynamic Form Action
                let updateUrl = "{{ route('labours.update', ':id') }}";
                updateUrl = updateUrl.replace(':id', labour.id);
                $('#editLabourForm').attr('action', updateUrl);

                // Show Modal
                $('#editLabourModal').modal('show');
            });
            $(document).on('click', '.changeRateBtn', function () {
                let btn = $(this);

                let labourId = btn.data('id');
                let labourName = btn.data('name');
                let labourRate = btn.data('rate');
                let lastVoucherDate = btn.data('last-voucher');
                $('#editLabourId').val(labourId);
                $('#editName').val(labourName);
                $('#currentLabRate').val(labourRate);
                $('#editRate').val(labourRate);

                // destroy old flatpickr instance if exists
                if ($('#applyFromDate')[0]._flatpickr) {
                    $('#applyFromDate')[0]._flatpickr.destroy();
                }

                // init datepicker
                flatpickr("#applyFromDate", {
                    dateFormat: "Y-m-d",
                    minDate: lastVoucherDate,   // cannot select before last voucher date
                    maxDate: "today",           // future disabled
                    defaultDate: "today"
                });

                $('#changeLabourRateModal').modal('show');
            });
            $(document).on('click', '.editSiteBtn', function() {

                let site = $(this).attr('SiteData');
                site = JSON.parse(site);

                // Fill fields
                $('#edit_site_id').val(site.id);
                $('#editSiteCode').val(site.site_code || 'Assigned when saved');
                $('#editSiteStatus').val(site.is_active === false || site.is_active === 0 ? '0' : '1');
                $('#editSiteStatusReason').val('');
                $('#editSiteName').val(site.site_name);
                $('#editSiteAddr').val(site.site_address);
                $('#edit_accounts_id').val(site.head_accounting_id).trigger('change');
                setTimeout(() => {
                    $('#edit_subaccounts_id').val(site.subhead_accounting_id).trigger('change');
                }, 1000);
                $('#editSiteModal').modal('show');
            });



            // ============================
            // ADD LABOUR
            // ============================
            siteReportDirectory=$.blueMultiDirectory.mount($('#siteVoucherListBodyDirectory'),'Site vouchers',{exports:false,markState:true,choiceValues:i=>i===2?siteChoices.map(x=>String(x.name).trim().replace(/\s+/g,' ')):[],explicitChoices:[2],onRender:syncSiteScope});
            siteDetailDirectory=$.blueMultiDirectory.mount($('#siteReportTableBodyDirectory'),'Site report',{exports:false,markState:true,fixedRows:true});
            personDirectory=$.blueMultiDirectory.mount($('#personAllBodyDirectory'),'Person wise report',{exports:false,markState:true,fixedRows:true,retainRows:true});
            contractorDirectory=$.blueMultiDirectory.mount($('#contractorDirectory'),'Contractors',{exports:false,markState:true});
            $('#createVoucher').prop('disabled',true);
            const $contractorForm=$('#contractorForm'),$contractorModal=$('#contractorEditor');
            let contractorRecords=[];
            let contractorAccountSelect=null;
            function loadContractors(){
                if(contractorRequest)return;
                const stop=$.blueTableSkeleton.begin($('#contractorBody'),{rows:10,directory:true});
                contractorRequest=$.ajax({url:"{{ route('contractors.index') }}",dataType:'json',headers:{Accept:'application/json'}})
                .done(res=>{
                    if(!res.success){$.blueUiFeedback.notify('error','Unable to load contractors.');return;}
                    contractorRecords=res.contractors||[];
                    const $account=$contractorForm.find('[name=project_head_subhead_id]');
                    const options=(res.accounts||[]).map(a=>({value:String(a.id),text:a.label}));
                    if(contractorAccountSelect){contractorAccountSelect.clear(true);contractorAccountSelect.clearOptions();contractorAccountSelect.addOptions(options);contractorAccountSelect.refreshOptions(false);}
                    else{
                        $account.empty().append($('<option>',{value:'',text:'Select active project account'}));
                        options.forEach(a=>$account.append($('<option>',a)));
                        if(window.TomSelect)contractorAccountSelect=new TomSelect($account[0],{create:false,placeholder:'Select active project account',dropdownParent:$contractorModal.find('.modal-content')[0]});
                    }
                    const $fresh=$('<table>').append($('<tbody>'));
                    contractorRecords.forEach(r=>{
                        const $row=$('<tr>'),$actions=$('<td>',{class:'actions text-nowrap'});
                        [r.code,r.name,r.phone,r.account_label,r.is_active?'Active':'Inactive'].forEach(v=>$row.append($('<td>').text(v??'')));
                        @can('update labour')
                        $actions.append($('<button>',{type:'button',class:'btn btn-sm btn-outline-primary contractor-edit',text:'Edit'}).data('record',r),
                            $('<button>',{type:'button',class:'btn btn-sm btn-outline-secondary contractor-status',text:r.is_active?'Deactivate':'Activate'}).data('record',r));
                        @endcan
                        $actions.append($('<a>',{class:'btn btn-sm btn-outline-primary',href:r.ledger_url,text:'Ledger'}));
                        $fresh.find('tbody').append($row.append($actions));
                    });
                    $.blueActionMenu.enhance($fresh.find('td.actions'));
                    contractorDirectory.replace($fresh);contractorLoaded=true;
                    $('#voucher_contractor_id,#payroll_contractor_id').each(function(){
                        const $select=$(this),prior=$select.val(),$default=$select.find('option[value=""]').first().clone();
                        $select.empty().append($default);
                        contractorRecords.filter(r=>r.is_active).forEach(r=>$select.append($('<option>',{value:r.id,text:r.code+' — '+r.name})));
                        $select.val($select.find('option').filter(function(){return String(this.value)===String(prior);}).length?prior:'');
                    });
                }).fail(xhr=>$.blueUiFeedback.failure($(),xhr,'Unable to load contractors.')).always(()=>{stop();contractorRequest=null;});
            }
            function openContractor(record){
                if(!contractorLoaded){$.blueUiFeedback.notify('warning','Load the contractor list before editing.');return;}
                $contractorForm[0].reset();if(contractorAccountSelect)contractorAccountSelect.clear(true);$contractorForm.find(':input').each(function(){$.blueValidationFeedback.clearField($(this));});
                $contractorForm.data('record',record||null);
                $('#contractorEditorTitle').text(record?'Edit Contractor':'Add Contractor');
                if(record){
                    ['code','name','phone','address'].forEach(k=>$contractorForm.find('[name='+k+']').val(record[k]??''));
                    if(contractorAccountSelect)contractorAccountSelect.setValue(String(record.account_id),true);else $contractorForm.find('[name=project_head_subhead_id]').val(String(record.account_id));
                }
                $contractorModal.modal('show');
            }
            $('#addContractor').on('click',()=>openContractor(null));
            $(document).on('click','.contractor-edit',function(){openContractor($(this).data('record'));});
            $contractorForm.on('submit',function(e){
                e.preventDefault();e.stopImmediatePropagation();
                if($contractorForm.data('busy')||!$.blueUiFeedback.validate($contractorForm))return;
                const record=$contractorForm.data('record'),$button=$contractorForm.find('button[type=submit]');
                $contractorForm.data('busy',true);$button.prop('disabled',true);
                function finish(){$contractorForm.removeData('busy');$button.prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Confirm save',text:record?'Update contractor?':'Add contractor?',confirmText:'Save'}).then(ok=>{
                    if(!ok){finish();return;}
                    $.ajax({url:record?record.update_url:"{{ route('contractors.store') }}",type:record?'PUT':'POST',data:$contractorForm.serialize(),dataType:'json',headers:{Accept:'application/json'}})
                    .done(res=>{if(!res.success){$.blueUiFeedback.notify('error',res.message||'Unable to save contractor.');return;}$contractorModal.modal('hide');loadContractors();$.blueUiFeedback.notify('success',res.message||'Contractor saved.');})
                    .fail(xhr=>$.blueUiFeedback.failure($contractorForm,xhr,'Unable to save contractor.')).always(finish);
                },finish);
            });
            $(document).on('click','.contractor-status',function(){
                const $button=$(this),record=$button.data('record');if($button.data('busy'))return;
                $button.data('busy',true).prop('disabled',true);
                function finish(){$button.removeData('busy').prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Change contractor status',text:(record.is_active?'Deactivate ':'Activate ')+record.name+'?',confirmText:'Confirm'}).then(ok=>{
                    if(!ok){finish();return;}
                    $.ajax({url:record.status_url,type:'PATCH',dataType:'json',headers:{Accept:'application/json'}})
                    .done(res=>{if(res.success){loadContractors();$.blueUiFeedback.notify('success',res.message||'Status updated.');}else $.blueUiFeedback.notify('error',res.message||'Unable to update status.');})
                    .fail(xhr=>$.blueUiFeedback.failure($(),xhr,'Unable to update status.')).always(finish);
                },finish);
            });
            // Delayed tabs need their existing directories initialized first.
            // Only activate a fixed permitted tab actually rendered by Blade.
            if (['contractorTab','attendance','siteReport','personReport'].includes(definitionTab)) {
                $('.labour-wrap .tab[data-tab="'+definitionTab+'"]').first().trigger('click');
            }
            const definitionDirectories={};
            ['labour','site'].forEach(function(kind){
                const $body=$('#'+kind+'TableBody'),$card=$body.closest('.card');
                if(!$body.length)return;
                $card.addClass('blue-labour-directory');
                try{
                    $.blueActionMenu.enhance($body.find('td:last-child'));
                    definitionDirectories[kind]=$.blueMultiDirectory.mount($card,kind==='site'?'Sites':'Labours');
                }finally{$body.removeClass('labour-initial-pending');}
            });
            fitLabourDefinition();requestAnimationFrame(fitLabourDefinition);
            function saveDefinition($form,kind,editing){
                if($form.data('definitionBusy')||!$.blueUiFeedback.validate($form))return;
                const $button=$form.find('button[type=submit],button:not([type])').last();
                $form.data('definitionBusy',true);$button.prop('disabled',true);
                function finish(){$form.removeData('definitionBusy');$button.prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Confirm save',text:'Save this '+kind+'?',confirmText:'Save'}).then(function(ok){
                    if(!ok){finish();return;}
                    const $body=$('#'+kind+'TableBody'),stop=$.blueTableSkeleton.begin($body,{directory:true});
                    $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(res){
                        if(!res.success){$.blueUiFeedback.notify('error',res.message||'Unable to save.');return;}
                        const $fresh=$('<table>').append($('<tbody>').html(res.view)),total=$fresh.find('tbody tr').length;
                        $.blueActionMenu.enhance($fresh.find('td:last-child'));
                        definitionDirectories[kind].replace($fresh);
                        $('#'+(kind==='site'?'siteCount':'labCount')).text(total);
                        if(!editing){$form[0].reset();$('#assignExistingLabour').trigger('change');}$form.closest('.modal').modal('hide');
                        if(kind==='labour' && $('#attnWeek').length && $('#attStartDate').val())loadWeekData();
                        $.blueUiFeedback.notify('success',res.message||'Saved successfully.');
                    }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save '+kind+'.');}).always(function(){stop();finish();});
                },finish);
            }
            $('#addLabourForm,#editLabourForm').attr({'novalidate':'novalidate','data-ajax':'off'}).on('submit',function(e){
                e.preventDefault();e.stopImmediatePropagation();saveDefinition($(this),'labour',this.id==='editLabourForm');
            });
            $('#editLabourRateForm').attr({'novalidate':'novalidate','data-ajax':'off'}).on('submit',function(e){
                e.preventDefault();e.stopImmediatePropagation();
                const $form=$(this),$button=$form.find('button[type=submit],button:not([type])').last();
                if($form.data('busy')||!$.blueUiFeedback.validate($form))return;
                $form.data('busy',true);$button.prop('disabled',true);
                function finish(){$form.removeData('busy');$button.prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Confirm rate change',text:'Apply this rate from the selected date?',confirmText:'Save'}).then(function(ok){
                    if(!ok){finish();return;}
                    $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(res){
                        if(!res.success){$.blueUiFeedback.notify('error',res.message||'Unable to update rate.');finish();return;}
                        $('#changeLabourRateModal').modal('hide');
                        const stop=$.blueTableSkeleton.begin($('#labourTableBody'),{directory:true});
                        $.ajax({url:"{{ route('labours.index') }}",type:'GET',dataType:'html'}).done(function(html){
                            const $fresh=$('<div>').append($.parseHTML(html)),$table=$fresh.find('#labourTable');
                            if(!$table.length){$.blueUiFeedback.notify('warning','Rate saved. Refresh the listing to see the new rate.');return;}
                            $.blueActionMenu.enhance($table.find('tbody td:last-child'));definitionDirectories.labour.replace($table.parent());
                            $.blueUiFeedback.notify('success',res.message||'Rate updated.');
                        }).fail(function(){$.blueUiFeedback.notify('warning','Rate saved. Refresh the listing to see the new rate.');}).always(function(){stop();finish();});
                    }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to update rate.');finish();});
                },finish);
            });
            $('.addSiteForm').attr({'novalidate':'novalidate','data-ajax':'off'}).each(function(){
                $(this).find('[name=accounts_id],[name=subaccounts_id],[name=site_name],[name=site_address]').prop('required',true);
            }).on('submit',function(e){
                e.preventDefault();e.stopImmediatePropagation();saveDefinition($(this),'site',$(this).closest('#editSiteModal').length>0);
            });
            $(document).on('click','.blue-definition-add',function(){$($(this).attr('data-definition-modal')).modal('show');}).on('click','.blue-definition-close',function(){$(this).closest('.modal').modal('hide');});
            $('#new-site-modal,#new-labour-modal,#editSiteModal,#editLabourModal').on('show.bs.modal',function(){$.blueValidationFeedback.clear($(this).find('form'));});
            // ============================
            // EDIT LABOUR
            // ============================
            function editLabour(id) {
                $.ajax({
                    url: `/labours/edit/${id}`,
                    type: "GET",
                    success: function(labour) {
                        $('#editLabourId').val(labour.id);
                        $('#edit_name').val(labour.name);
                        $('#edit_father_name').val(labour.father_name);
                        $('#edit_cnic').val(labour.cnic);
                        $('#edit_contact_no').val(labour.contact_no);
                        $('#edit_trade').val(labour.trade);
                        $('#edit_site').val(labour.site);
                        $('#edit_joining_date').val(labour.joining_date);
                        $('#editLabourModal').modal('show');
                    }
                });
            }


            // ============================
            // DELETE LABOUR
            // ============================
            function deleteLabour(id) {
                if (!confirm('Are you sure you want to delete this labour?')) return;

                $.ajax({
                    url: `/labours/delete/${id}`,
                    type: "DELETE",
                    success: function(res) {
                        if (res.success) {
                            loadLabours();
                            alert('Deleted successfully!');
                        }
                    },
                    error: function(err) {
                        alert('Error deleting!');
                    }
                });
            }

            // ============================
            // ATTENDANCE
            // ============================
            function loadAttendance() {
                $.ajax({
                    url: "{{ route('labours.index') }}",
                    type: "GET",
                    success: function(data) {
                        let tbody = $('#attendanceTable tbody');
                        tbody.empty();
                        data.forEach((labour, i) => {
                            tbody.append(`
                                                                                                <tr>
                                                                                                    <td>${i + 1}</td>
                                                                                                    <td>${labour.name}</td>
                                                                                                    <td>
                                                                                                        <select class="form-select attendance-status" data-id="${labour.id}">
                                                                                                            <option value="Present">Present</option>
                                                                                                            <option value="Absent">Absent</option>
                                                                                                            <option value="Leave">Leave</option>
                                                                                                        </select>
                                                                                                    </td>
                                                                                                </tr>
                                                                                            `);
                        });
                    }
                });
            }

            $('#addAttendanceForm').on('submit', function(e) {
                e.preventDefault();

                const $form=$(this),$button=$('#btnSaveAttn');
                if($form.data('busy')||!$.blueUiFeedback.validate($form))return;
                $form.data('busy',true);$button.prop('disabled',true);
                function finish(){$form.removeData('busy');$button.prop('disabled',false);}
                let formData=$form.serialize();
                $.blueUiFeedback.confirm({title:'Save labour attendance?',confirmText:'Yes, Save'}).then(function(ok){
                    if(!ok){finish();return;}

                $.ajax({
                    url: "{{ route('labours.attendance') }}",
                    type: "POST",
                    data: formData,
                    success: function(res) {
                        if (res.success) {

                            let row = res.data;

                            // Find cell using safer selectors
                            let cell = $(
                                `.cell[data-id="${row.labour_id}"][data-date="${row.date}"]`
                            );

                            if (cell.length) {

                                // Determine icon + class
                                let icon = '-';
                                let iconClass = 'none';

                                if (row.hours == 4 || row.status === 'leave') {
                                    icon = 'H';
                                    iconClass = 'leave';
                                } else if (row.status === 'present') {
                                    icon = '✓';
                                    iconClass = 'tick';
                                } else if (row.status === 'absent') {
                                    icon = '✗';
                                    iconClass = 'cross';
                                }

                                // Update main icon
                                let mainIcon = cell.find('.ico').first();
                                const siteName=$('#mSite option:selected').text().trim();
                                if(siteName)mainIcon.attr('data-attendance-tooltip','Site: '+siteName);else mainIcon.removeAttr('data-attendance-tooltip');
                                mainIcon.text(icon)
                                    .removeClass('tick cross leave none')
                                    .addClass(iconClass);

                                // Remove old OT badge
                                cell.find('.ot-badge').remove();

                                // Add new OT badge if OT > 0
                                if (row.ot_hours > 0) {
                                    cell.append(
                                        `<span class="ico tick ot-badge" style="margin-left:3px">${parseFloat(row.ot_hours)}</span>`
                                    );
                                }

                                // Update stored JSON inside data-user
                                let updatedData = {
                                    id: row.labour_id,
                                    name: row.name,
                                    role: row.role,
                                    date: row.date,
                                    status: row.status,
                                    hours: row.hours,
                                    ot: parseFloat(row.ot_hours),
                                    site: row.site_id,
                                    rate: row.rate,
                                    amount: row.amount,
                                };

                                cell.attr("data-user", JSON.stringify(updatedData));

                                // highlight cell
                                cell.addClass("updated");
                                setTimeout(() => cell.removeClass("updated"), 1500);
                            }
                        }

                        if(res.success){$('#attnModal').modal('hide');$.blueUiFeedback.notify('success',res.message||'Attendance saved successfully.');}
                        else $.blueUiFeedback.notify('error',res.message||'Attendance could not be saved.');
                    },
                    error: function(xhr) {$.blueUiFeedback.failure($form,xhr,'Error saving attendance.');},complete:finish
                });
                },finish);
            });
	            $(document).on('click','#reportBtnSiteRun,#voucherBtnSiteRun',function(e){
                e.preventDefault();
                const site=$('#repSite').val();if(!site){$.blueUiFeedback.notify('warning','Select one active Site from the Site heading.');return;}
                const mode=this.id;
                resetSiteContext();const generation=siteGeneration;
                const data={_token:"{{ csrf_token() }}",week:$('#repFrom').val(),start_date:$('#repStartDate').val(),end_date:$('#repEndDate').val(),site_id:site,id:mode};
                const stop=$.blueTableSkeleton.begin($('#siteReportTableBody'),{rows:10,directory:true});
                detailRequest=$.ajax({url:"{{ route('labours.report') }}",type:'POST',data,dataType:'json',headers:{Accept:'application/json'}})
                .done(res=>{
                    if(generation!==siteGeneration)return;
                    if(!res.success){$.blueUiFeedback.notify('error',res.message||'Unable to load report.');return;}
                    siteDetailDirectory.replace(freshTable(res.view));
                    if(!(res.attendanceIds||[]).length){$.blueUiFeedback.notify('info','No attendance records found for the selected week and site.');return;}
                    if(mode==='voucherBtnSiteRun'&&String(res.site_id)===String(site)){
                        $('#startDateV').val(res.start_date);$('#endDateV').val(res.end_date);$('#site_id').val(res.site_id);
                        $('#attendance_ids').val(res.attendanceIds);$('#detail').val(res.reports);$('#amount').val(res.total_amount);$('#createVoucher').prop('disabled',false);
                    }
                }).fail((xhr,status)=>{if(status!=='abort'&&generation===siteGeneration)$.blueUiFeedback.failure($('#sitePrintForm'),xhr,'Unable to load report.');}).always(stop);
            });
            $('#pFrom').on('change',function(){personGeneration++;personLoaded=false;if(personRequest)personRequest.abort();if(personDirectory)personDirectory.replace(freshTable(''));});
            $(document).on('click','#btnPersonRun',function(e){
                e.preventDefault();if(personPaymentBusy)return;const generation=++personGeneration;personLoaded=false;if(personRequest)personRequest.abort();
                const stop=$.blueTableSkeleton.begin($('#personAllBody'),{rows:10,directory:true});
                personRequest=$.ajax({url:"{{ route('labours.person.report') }}",type:'POST',data:{_token:"{{ csrf_token() }}",week:$('#pFrom').val(),start_date:$('#pStartDate').val(),end_date:$('#pEndDate').val(),search:''},dataType:'json',headers:{Accept:'application/json'}})
                .done(res=>{if(generation!==personGeneration)return;if(res.success){personDirectory.replace(freshTable(res.view));personLoaded=true;}else $.blueUiFeedback.notify('error',res.message||'Unable to load report.');})
                .fail((xhr,status)=>{if(status!=='abort'&&generation===personGeneration)$.blueUiFeedback.failure($('#personWiseForm'),xhr,'Unable to load report.');}).always(stop);
            });

            // ============================
            // REPORTS
            // ============================
            function loadReports() {
                $.ajax({
                    url: "{{ route('labours.report') }}",
                    type: "GET",
                    success: function(data) {
                        let tbody = $('#reportTable tbody');
                        tbody.empty();
                        data.forEach((row, i) => {
                            tbody.append(`
                                                                                                <tr>
                                                                                                    <td>${i + 1}</td>
                                                                                                    <td>${row.labour.name}</td>
                                                                                                    <td>${row.date}</td>
                                                                                                    <td>${row.status}</td>
                                                                                                </tr>
                                                                                            `);
                        });
                    },
                    error: function(err) {
                        alert('Failed to load report');
                    }
                });
            }

            // ============================
            // INIT ON PAGE LOAD
            // ============================
            // loadLabours();
            // loadAttendance();
            // loadReports();
            // Fetch Sub-Accounts dynamically via AJAX when account is selected
            $(document).on('change', '#accounts_id', function() {
                const accountID = $(this).val();
                const subAccountSelect = $('#subaccounts_id');

                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            projectID: {{ getSelectedTown() }}, // Replace with the dynamic project ID if applicable
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}' // CSRF token for Laravel
                        },
                        success: function(response) {
                            // Clear and populate the sub-account dropdown
                            subAccountSelect.empty().append(
                                '<option value="">Select Sub-Account</option>');

                            if (response.length > 0) {
                                $.each(response, function(index, item) {
                                    if (item.subhead_accounting) {
                                        subAccountSelect.append('<option value="' + item
                                            .subhead_accounting_id + '">' + item.subhead_accounting
                                            .name + '</option>');
                                    }
                                });
                            } else {
                                alert('No sub-accounts found for the selected account.');
                            }
                        },
                        error: function(xhr, status, error) {
                            alert('Error: ' + error);
                        }
                    });
                } else {
                    // Reset the sub-account dropdown if no account is selected
                    subAccountSelect.empty().append('<option value="">Select Sub-Account</option>');
                }
            });
            $(document).on('change', '#edit_accounts_id', function() {
                const accountID = $(this).val();
                const subAccountSelect = $('#edit_subaccounts_id');

                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            projectID: {{ getSelectedTown() }}, // Replace with the dynamic project ID if applicable
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}' // CSRF token for Laravel
                        },
                        success: function(response) {
                            // Clear and populate the sub-account dropdown
                            subAccountSelect.empty().append(
                                '<option value="">Select Sub-Account</option>');

                            if (response.length > 0) {
                                $.each(response, function(index, item) {
                                    if (item.subhead_accounting) {
                                        subAccountSelect.append('<option value="' + item
                                            .subhead_accounting_id + '">' + item.subhead_accounting
                                            .name + '</option>');
                                    }
                                });
                            } else {
                                alert('No sub-accounts found for the selected account.');
                            }
                        },
                        error: function(xhr, status, error) {
                            alert('Error: ' + error);
                        }
                    });
                } else {
                    // Reset the sub-account dropdown if no account is selected
                    subAccountSelect.empty().append('<option value="">Select Sub-Account</option>');
                }
            });

            // function changeWeek(offset) {
            //     let current = $('#attnWeek').val(); // "2025-W05"
            //     if (!current) return;

            //     let [year, week] = current.split('-W');
            //     week = parseInt(week) + offset;

            //     if (week < 1) {
            //         year--;
            //         week = 52;
            //     }
            //     if (week > 52) {
            //         year++;
            //         week = 1;
            //     }

            //     let newWeek = `${year}-W${String(week).padStart(2, '0')}`;
            //     $('#attnWeek').val(newWeek).attr('value', newWeek);

            //     loadWeekData();
            // }

            // $('#btnAttnPrev').on('click', () => changeWeek(-1));
            // $('#btnAttnNext').on('click', () => changeWeek(1));

            $(document).on('input', '.labour_amount', function() {
                let labourAmount = 0;
                let totalAmount = 0;
                $('.labour_amount').each(function() {
                    let row = $(this);
                    labourAmount = row.val();
                    if (labourAmount <= 0) return;
                    totalAmount += parseFloat(labourAmount);
                });
                $('#totalVoucherAmount').text(totalAmount);
            })

            $('#attnWeek, #attnSiteFilter').on('change', loadWeekData);
            $('#attnSearch').on('input', loadWeekData);
            $(document).on('click','#createLabourVoucher',function(e){
                e.preventDefault();e.stopPropagation();
                if(personPaymentBusy||!personLoaded)return;
                const $button=$(this),allLabours=[],invalid=[];
                const week=$('#pFrom').val(),start_date=$('#pStartDate').val(),end_date=$('#pEndDate').val(),contractor_id=$('#payroll_contractor_id').val()||null,generation=personGeneration;
                $(personDirectory.allRows()).each(function(){
                    const row=$(this),labourId=row.data('id'),$amount=row.find('.labour_amount'),raw=$amount.val(),labourAmount=raw?Number(raw):0;
                    if(raw&&(labourAmount<0||!Number.isFinite(labourAmount))){invalid.push({field:$amount,message:'Enter a valid non-negative amount.'});return;}
                    if(labourAmount<=0)return;
                    allLabours.push({
                        id: labourId,
                        name: row.data('name'),
                        mobile: row.data('mobile'),
                        role: row.data('role'),
                        rate: row.data('rate'),
                        advance: row.data('advance'),
                        attendanceDates: row.data('attendance-dates'),
                        amount: labourAmount
                    });
                });
                if(invalid.length){$.blueValidationFeedback.showFields(invalid);$.blueUiFeedback.notify('error','Correct the invalid payment amounts.');return;}
                if(!allLabours.length){$.blueUiFeedback.notify('warning','Enter an amount for at least one labour.');return;}
                personPaymentBusy=true;$button.prop('disabled',true);$('#pFrom,#prevWeek_pFrom,#nextWeek_pFrom,#btnPersonRun,#payroll_contractor_id,.labour_amount').prop('disabled',true);
                function finish(){personPaymentBusy=false;$button.prop('disabled',false);$('#pFrom,#prevWeek_pFrom,#nextWeek_pFrom,#btnPersonRun,#payroll_contractor_id,.labour_amount').prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Create labour voucher',text:'Create voucher for '+allLabours.length+' labour record(s) with entered amounts across all report pages?',confirmText:'Create'}).then(ok=>{
                    if(!ok||generation!==personGeneration){finish();return;}
                    $.ajax({url:"{{ route('labours.payment') }}",type:'POST',data:{labours:allLabours,contractor_id,week,start_date,end_date,search:'',_token:'{{ csrf_token() }}'}})
                    .done(res=>{
                        if(res.success===false){$.blueUiFeedback.notify('error',res.message||'Unable to create voucher.');return;}
                        if(res.view)personDirectory.replace(freshTable(res.view));
                        $('.labour_amount').val('');$('#totalVoucherAmount').text('');
                        if(!res.view&&res.data?.posting_batch_id){finish();$('#btnPersonRun').trigger('click');}
                        $.blueUiFeedback.notify('success',res.message||'Operation completed successfully.');
                    }).fail(xhr=>$.blueUiFeedback.failure($(),xhr,'Unable to create labour voucher.')).always(finish);
                },finish);
            });
            $(document).on('click', '#btnPersonExport', function(e) {
                e.preventDefault();
                e.stopPropagation();

                $('#laboursData').empty();
                if(personLoaded)$('#laboursData').append($('<input>',{type:'hidden',name:'report_filter_applied',value:'1'}));
                $(personLoaded?personDirectory.matchingRows():[]).each(function() {
                    let row = $(this);
                    let labourId = row.data('id');
                    $('#laboursData').append($('<input>',{type:'hidden',name:'report_labour_ids[]',value:labourId}));
                    let labourAmount = row.find('.labour_amount').val();
                    labourAmount = labourAmount ? parseFloat(labourAmount) : 0;

                    if (labourAmount <= 0) return;

                    $('#laboursData').append(`<input type="hidden" name="labour_` + labourId +
                        `" value='` + labourAmount + `'>`);
                });
                $('#personWiseForm').submit();
            });
        });

        function loadWeekData() {
            let attnWeek = $('#attnWeek').val() || $('#attnWeek').attr('value');
            // console.log(attnWeek);
            let startDate = $('#attStartDate').val();
            let endDate = $('#attEndDate').val();
            console.log(startDate, endDate);


            $.ajax({
                url: "{{ route('attendance.week.load') }}",
                type: "GET",
                data: {
                    week: attnWeek,
                    start_date: startDate,
                    end_date: endDate,
                    site_id: $('#attnSiteFilter').val(),
                    search: $('#attnSearch').val(),
                },
                success: function(res) {
                    // $('#attnWeek').val(attnWeek).attr('value', attnWeek);
                    $('#attnBoardWrapper').html(res.view);
                    $('#floating-tooltip').hide();
                    initAttendanceScrollSync();
                }
            });
        }

        function initAttendanceScrollSync() {

            let syncing = false;
            const $rows=$('#attnRows');
            if($rows.length&&$rows.is(':visible'))$('#attnBoard').css('--attn-scrollbar-width',Math.max(0,$rows[0].offsetWidth-$rows[0].clientWidth)+'px');

            $('#attnLabours').off('scroll.attn');
            $('#attnRows').off('scroll.attn');

            $('#attnLabours').on('scroll.attn', function() {
                if (syncing) return;
                syncing = true;
                $('#attnRows').scrollTop(this.scrollTop);
                syncing = false;
            });

            $('#attnRows').on('scroll.attn', function() {
                if (syncing) return;
                syncing = true;
                $('#attnLabours').scrollTop(this.scrollTop);
                syncing = false;
            });
        }

        initAttendanceScrollSync();
        $(document).ready(function() {

            // Create tooltip once
            const $tooltip = $('<div id="floating-tooltip"></div>').appendTo('body');

            $(document).on({
                mouseenter: function() {
                    const message=$.trim($(this).attr('data-attendance-tooltip')||$(this).attr('data-tooltip')||'');
                    if(!message){$tooltip.hide();return;}
                    $tooltip.text(message).show();
                },

                mousemove: function(e) {
                    const offset = 12;

                    let x = e.clientX + offset;
                    let y = e.clientY + offset;

                    // Prevent viewport overflow
                    if (x + $tooltip.outerWidth() > $(window).width()) {
                        x = e.clientX - $tooltip.outerWidth() - offset;
                    }

                    if (y + $tooltip.outerHeight() > $(window).height()) {
                        y = e.clientY - $tooltip.outerHeight() - offset;
                    }

                    $tooltip.css({
                        left: x + 'px',
                        top: y + 'px'
                    });
                },

                mouseleave: function() {
                    $tooltip.hide();
                }
            }, '.labour-tooltip,[data-attendance-tooltip]');
            $(document).on('scroll.attnTooltip','#attnRows,#attnLabours',function(){$tooltip.hide();});



        });
    </script>
@endsection
