<?php

// error_reporting(E_ALL);
// ini_set('display_errors', 1);
/*
* Tangerine365 Auth Implemention
*
* Contributors
* @authors
* Semeton Balogun <semeton@zercomsystems.com>
* Samuel <samuel@zercomsystems.com>
* Ebenezer Ogidiolu <ebenezer@zercomsystems.com>
* Copyright (c) 2024 (Tangerine365)
* Current project url - https://semeton.formalms.xyz
*
*/


use Auth\Controllers\RegisterController;
use Auth\Library\RequestHandler;

const LMS = true;
const IN_FORMA = true;
const IS_API = true;
const _API_DEBUG = true;
const _deeppath_ = '../';
require __DIR__ . '/../base.php';

const DOMAIN_SUFFIX = '';
require_once './services/HttpService.php';
require_once './layout/vendor/autoload.php';
require_once './lib/RequestHandler.php';
require_once './controllers/RegisterController.php';
require_once _base_ . '/lib/lib.template.php';
require_once _base_ . '/lib/Database/FormaMigrator.php';
require_once _base_ . '/vendor/autoload.php';


// // initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(CHECK_SYSTEM_STATUS);

$regcontroller = new RegisterController();
$baseUrl = $regcontroller->getBaseUrl();

$errormessage = [];
//Handle ajax call here
if (isset($_POST['fromAjax']) && isset($_POST['action'])) {
  header('Content-Type: application/json');
  $response = [];
  switch(strtolower($_POST['action'])) {
    case 'registeruser':
      $requesthandler = new RequestHandler($_POST);
      $response = $requesthandler->run();
      break;
    default:
      $response = [
        'success' => false,
        'message' => 'Invalid request, please try again.',
        'data' => $_POST
      ];
  }
  echo json_encode($response);
  exit;
}


/**
 * TODO: Load up the registration form from here. Whatever form or ui created will be
 * boostrapped here. Be sure to require the necessary files at the top of this file.
 *
 * Take note @Samuel and @Ebenezer
 */

// echo "=== Auth page is up ===";

$loader = new Twig\Loader\FilesystemLoader('layout');
$twig = new Twig\Environment($loader);
echo $twig->render('templates/register.html.twig', ['errors' => $errormessage]);