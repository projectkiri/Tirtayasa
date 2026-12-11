<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Tirtayasa extends BaseConfig {

    public $regions = array(
        'bdo' => array(
            'lat' => -6.91474,
            'lon' => 107.60981,
            'radius' => 17000,
            'zoom' => 12,
            'searchplace_regex' => ', *(bandung|bdg)$',
            'name' => 'Bandung'
        ),
        'cgk' => array(
            'lat' => -6.21154,
            'lon' => 106.84517,
            'radius' => 15000,
            'zoom' => 11,
            'searchplace_regex' => ', *(jakarta|jkt)$',
            'name' => 'Jakarta'
        )
    );

    public $languages = array(
        'en' => [
            'name' => 'English'
        ],
        'id' => [
            'name' => 'Bahasa Indonesia'
        ]
    );

    public $routing_alternatives = array(
        /* Normal */
        array(
            'mw' => 0.75,
            'wm' => 1,
            'pt' => 0.15
        ),
        /* Prefer walking */
        array(
            'mw' => 1,
            'wm' => 0.75,
            'pt' => 0.15
        ),
        /* Avoid transfers */
        array(
            'mw' => 0.75,
            'wm' => 1,
            'pt' => 0.45
        ),
    );

    public $searchplace_maxresult = 10;

    // Driver pricing (in IDR)
    public $driver_base_fare = 5000;   // Tarif dasar per penumpang
    public $driver_per_km_rate = 2000; // Tarif per km per penumpang

    // Auto trip-status proximity thresholds, based on the driver's GPS (in km).
    // Generous defaults to tolerate GPS inaccuracy; the driver can always override manually.
    public $driver_pickup_radius_km = 0.2;  // Within this radius of pickup -> trip becomes "onboard"
    public $driver_dropoff_radius_km = 0.3; // Within this radius of dropoff -> trip becomes "completed"

    public $speed_walk = 5; // km/h
    public $url_geocode = 'https://maps.googleapis.com/maps/api/geocode/json';
    public $url_searchplace = 'https://maps.googleapis.com/maps/api/place/findplacefromtext/json';
}
