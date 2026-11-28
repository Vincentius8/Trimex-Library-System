<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

extract((new Trimex\RegistrationController())->registerFaculty(), EXTR_SKIP);
