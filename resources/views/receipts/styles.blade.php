<style>
    body {
        margin: 0;
        color: #111111;
        background: #ffffff;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    table { border-collapse: collapse; border-spacing: 0; }
    table.sheet {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
        background: #ffffff;
        color: #111111;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    table.sheet td,
    table.sheet div {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .for-print .en, .for-print .en div {
        font-family: "Segoe UI", Arial, Helvetica, sans-serif;
    }
    .for-print .ar, .for-print .ar div {
        font-family: "Cairo", Tahoma, "Segoe UI", sans-serif;
    }
    .for-print .mid, .for-print .mid td {
        font-family: "Cairo", "Segoe UI", Tahoma, sans-serif;
    }
    .for-pdf .en, .for-pdf .en div {
        font-family: dejavusans;
    }
    .for-pdf .ar, .for-pdf .ar div {
        font-family: xbriyaz;
    }
    .for-pdf .mid, .for-pdf .mid td {
        font-family: xbriyaz;
    }
    td.band {
        padding: 0 0 8px;
        border-bottom: 1px solid #111111;
        vertical-align: bottom;
    }
    td.brand {
        font-size: 17px;
        font-weight: bold;
        color: #111111;
        line-height: 1.35;
        padding: 0 10px;
        border: 0;
        vertical-align: bottom;
        white-space: nowrap;
    }
    td.en { direction: ltr; text-align: left; unicode-bidi: isolate; }
    td.ar { direction: rtl; text-align: right; unicode-bidi: isolate; }
    tr.data > td {
        border-top: 0;
        border-left: 0;
        border-right: 0;
        border-bottom: 1px solid #111111;
        padding: 8px 12px;
        vertical-align: middle;
    }
    tr.split td {
        height: 12px;
        padding: 0;
        border: 0;
        border-top: 3px solid #111111;
        border-bottom: 1px solid #111111;
        background: #ececec;
    }
    tr.amount > td { padding: 12px; }
    td.lbl {
        width: 28%;
        font-size: 14px;
        color: #2b2622;
        font-weight: 600;
        line-height: 1.35;
    }
    td.mid {
        width: 44%;
        text-align: center;
        color: #000000;
        font-size: 16px;
        font-weight: 600;
        line-height: 1.45;
        unicode-bidi: isolate;
        white-space: normal;
        word-wrap: break-word;
        overflow-wrap: break-word;
    }
    td.place-name { font-size: 16px; font-weight: 600; line-height: 1.35; color: #000000; }
    td.heading {
        padding: 10px 12px;
        border-top: 0;
        border-left: 0;
        border-right: 0;
        border-bottom: 1px solid #111111;
        vertical-align: middle;
    }
    table.pair { width: 100%; table-layout: fixed; border-collapse: collapse; }
    td.title {
        font-size: 24px;
        font-weight: bold;
        color: #111111;
        line-height: 1.3;
        padding: 0 6px;
        border: 0;
        vertical-align: middle;
        white-space: normal;
        word-wrap: break-word;
        overflow-wrap: break-word;
    }
    td.no-value {
        font-size: 19px;
        font-weight: bold;
        color: #000000;
        line-height: 1.2;
        direction: ltr;
        white-space: nowrap;
    }
    td.amount-value {
        font-size: 21px;
        font-weight: bold;
        color: #000000;
        line-height: 1.2;
        white-space: nowrap;
    }
    table.bits { border-collapse: collapse; margin: 0 auto; }
    table.bits td.bit {
        border: 0;
        padding: 0;
        font-size: 16px;
        font-weight: 600;
        color: #000000;
        direction: ltr;
        white-space: nowrap;
        line-height: 1.2;
        text-align: left;
    }
    table.bits td.bit.gap { padding-left: 6px; }
    table.bits td.bit-lg { font-size: 21px; font-weight: bold; color: #000000; }
    td.sign-cell { padding: 0; border-bottom: 1px solid #111111; border-left: 0; border-right: 0; vertical-align: top; }
    table.signs { width: 100%; border-collapse: collapse; }
    td.sign { width: 33.33%; text-align: center; vertical-align: top; padding: 14px 8px 12px; border: 0; }
    td.sign.split { border-left: 1px solid #111111; }
    .sign-en { font-size: 14px; font-weight: bold; color: #111111; line-height: 1.3; padding-bottom: 8px; text-align: center; }
    table.sign-rule { border-collapse: collapse; margin: 0 auto; }
    td.sign-pad {
        border: 0;
        border-bottom: 1px solid #111111;
        height: 40px;
        vertical-align: bottom;
        text-align: center;
        padding: 0 4px 2px;
    }
    td.sign-pad img { height: 32px; max-width: 110px; }
    .sign-ar { font-size: 13px; color: #2b2622; line-height: 1.4; padding-top: 8px; text-align: center; font-weight: 600; }
    td.foot-cell { padding: 0; border: 0; vertical-align: top; }
    td.foot {
        color: #2b2622;
        font-size: 12px;
        line-height: 1.45;
        font-weight: 600;
        padding: 10px 14px 2px;
        border: 0;
        vertical-align: top;
    }
    .for-pdf td.lbl,
    .for-pdf td.mid,
    .for-pdf td.place-name,
    .for-pdf table.bits td.bit,
    .for-pdf .sign-ar,
    .for-pdf td.foot {
        font-weight: bold;
    }
</style>
