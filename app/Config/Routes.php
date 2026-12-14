<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Mainpage::index');
$routes->get('/mainpage/js/(:segment)', 'Mainpage::js/$1');
$routes->get('/api', 'Api::index');
$routes->post('/api', 'Api::index');
$routes->get('/dev', 'Dev::index');
$routes->post('/dev/auth', 'Dev::auth');
$routes->get('/dev/logout', 'Dev::logout');
$routes->get('/dev/profile', 'Dev::profile');
$routes->post('/dev/profile', 'Dev::profile');
$routes->get('/dev/register', 'Dev::register');
$routes->post('/dev/register', 'Dev::register');
$routes->get('/dev/apikeys', 'Dev::apikeys');
$routes->get('/dev/apikeys/(:segment)', 'Dev::apikeys/$1');
$routes->post('/dev/apikeys/(:segment)', 'Dev::apikeys/$1');
$routes->get('/dev/drivers', 'Dev::drivers');
$routes->get('/dev/drivers/(:segment)', 'Dev::drivers/$1');
$routes->get('/driver', 'Driver::index');
$routes->get('/driver/login', 'Driver::login');
$routes->post('/driver/auth', 'Driver::auth');
$routes->get('/driver/register', 'Driver::register');
$routes->post('/driver/do_register', 'Driver::do_register');
$routes->get('/driver/logout', 'Driver::logout');
$routes->post('/driver/update_location', 'Driver::update_location');
$routes->post('/driver/update_trip_status', 'Driver::update_trip_status');
$routes->get('/scheduled/daily/(:segment)', 'Scheduled::daily/$1');
$routes->get('/scheduled/monthly/(:segment)', 'Scheduled::monthly/$1');
$routes->get('/migrate', 'Migrate::index');
