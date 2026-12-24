<?php
// /SonaCMS/app/ping.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Keep-alive (3.7). Admin screens call this every few minutes, but only while
// someone is actually typing, clicking or scrolling, so a long editing session
// isn't logged out by the idle timeout mid-page. An unattended screen stops
// pinging and times out as normal. auth.php does the work (it records the
// activity); this file just answers.

require __DIR__ . '/auth.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo 'ok';
