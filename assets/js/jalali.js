/* تقویم جلالی + قالب‌بندی فارسی — بدون وابستگی خارجی */
(function () {
  'use strict';

  function div(a, b) { return Math.floor(a / b); }

  function g2j(gy, gm, gd) {
    var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    var gy2 = gm > 2 ? gy + 1 : gy;
    var days = 355666 + 365 * gy + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
    var jy = -1595 + 33 * div(days, 12053);
    days %= 12053;
    jy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) { jy += div(days - 1, 365); days = (days - 1) % 365; }
    var jm, jd;
    if (days < 186) { jm = 1 + div(days, 31); jd = 1 + days % 31; }
    else { jm = 7 + div(days - 186, 30); jd = 1 + (days - 186) % 30; }
    return [jy, jm, jd];
  }

  function j2g(jy, jm, jd) {
    jy += 1595;
    var days = -355668 + 365 * jy + div(jy, 33) * 8 + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
    var gy = 400 * div(days, 146097);
    days %= 146097;
    if (days > 36524) {
      gy += 100 * div(--days, 36524);
      days %= 36524;
      if (days >= 365) days++;
    }
    gy += 4 * div(days, 1461);
    days %= 1461;
    if (days > 365) { gy += div(days - 1, 365); days = (days - 1) % 365; }
    var gd = days + 1;
    var leap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
    var sal = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    var gm = 0;
    while (gm < 13 && gd > sal[gm]) { gd -= sal[gm]; gm++; }
    return [gy, gm, gd];
  }

  var FA = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  var MONTHS = ['', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  var DAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];

  function faDigits(s) {
    return String(s).replace(/[0-9]/g, function (d) { return FA[+d]; });
  }
  function enDigits(s) {
    return String(s)
      .replace(/[۰-۹]/g, function (d) { return String(FA.indexOf(d)); })
      .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); });
  }
  function pad2(n) { return (n < 10 ? '0' : '') + n; }

  function money(n) {
    n = Math.round(Number(n) || 0);
    return faDigits(n.toLocaleString('en-US').replace(/,/g, '٬'));
  }

  /** «۱۴۰۵/۰۵/۰۲» از Date یا رشته‌ی تاریخ سرور */
  function jshort(d) {
    d = d instanceof Date ? d : new Date(String(d).replace(' ', 'T'));
    if (isNaN(d)) return '—';
    var j = g2j(d.getFullYear(), d.getMonth() + 1, d.getDate());
    return faDigits(j[0] + '/' + pad2(j[1]) + '/' + pad2(j[2]));
  }

  /** «شنبه ۲ مرداد — ۱۴:۳۰» */
  function jfull(d) {
    d = d instanceof Date ? d : new Date(String(d).replace(' ', 'T'));
    if (isNaN(d)) return '—';
    var j = g2j(d.getFullYear(), d.getMonth() + 1, d.getDate());
    return DAYS[d.getDay()] + ' ' + faDigits(j[2]) + ' ' + MONTHS[j[1]] +
      ' — ' + faDigits(pad2(d.getHours()) + ':' + pad2(d.getMinutes()));
  }

  window.Jalali = {
    g2j: g2j, j2g: j2g,
    faDigits: faDigits, enDigits: enDigits,
    money: money, jshort: jshort, jfull: jfull,
    months: MONTHS
  };
})();
