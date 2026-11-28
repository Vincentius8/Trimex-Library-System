<?php

require_once __DIR__ . '/vendor/autoload.php';

(new Trimex\Attendance\AttendanceController())->record($_POST['rfid'] ?? null);
