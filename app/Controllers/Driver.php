<?php

namespace App\Controllers;

class Driver extends BaseController {

    public function index() {
        $driver = $this->_requireLogin();
        if (!$driver) return redirect()->to('driver/login');

        $data = array(
            'driver' => $driver,
            'trackLabel' => model('DriverModel')->getTrackName($driver->trackTypeId, $driver->trackId),
            'trips' => model('DriverModel')->getActiveTripsByTrack($driver->trackTypeId, $driver->trackId),
            'summary' => model('DriverModel')->getTripSummaryByTrack($driver->trackTypeId, $driver->trackId),
        );
        return view('driver/dashboard', $data);
    }

    public function login() {
        if (session()->has('driverId')) {
            return redirect()->to('driver');
        }
        return view('driver/login');
    }

    public function auth() {
        $phone = model('DriverModel')->normalizePhone($this->request->getPost('phone'));
        $password = $this->request->getPost('password');

        $driver = model('DriverModel')->authenticate($phone, $password);
        if (!$driver) {
            session()->setFlashdata('error', 'Nomor HP atau password salah.');
            return redirect()->to('driver/login');
        }
        if ($driver->status === 'pending') {
            session()->setFlashdata('error', 'Akun Anda masih menunggu verifikasi admin. Silakan coba lagi nanti.');
            return redirect()->to('driver/login');
        }
        if ($driver->status === 'rejected') {
            session()->setFlashdata('error', 'Pendaftaran akun Anda ditolak. Hubungi admin untuk informasi lebih lanjut.');
            return redirect()->to('driver/login');
        }
        session()->set('driverId', $driver->driverId);
        return redirect()->to('driver');
    }

    public function register() {
        if (session()->get('driverId')) {
            return redirect()->to('driver');
        }
        $tracks = model('DriverModel')->getTracks();
        return view('driver/register', array('tracks' => $tracks));
    }

    public function do_register() {
        $phone = model('DriverModel')->normalizePhone($this->request->getPost('phone'));
        $password = $this->request->getPost('password');
        $name = $this->request->getPost('name');
        $track = $this->request->getPost('track');
        $region = $this->request->getPost('region');

        if (empty($phone) || empty($password) || empty($name) || empty($track)) {
            session()->setFlashdata('error', 'Semua field harus diisi.');
            return redirect()->to('driver/register');
        }

        if (!model('DriverModel')->isValidPhone($phone)) {
            session()->setFlashdata('error', 'Nomor HP tidak valid. Gunakan format 08xxxxxxxxxx.');
            return redirect()->to('driver/register');
        }

        if (strlen($password) < 6) {
            session()->setFlashdata('error', 'Password minimal 6 karakter.');
            return redirect()->to('driver/register');
        }

        if (model('DriverModel')->phoneExists($phone)) {
            session()->setFlashdata('error', 'Nomor HP sudah terdaftar.');
            return redirect()->to('driver/register');
        }

        if (strpos($track, '|') === false) {
            session()->setFlashdata('error', 'Trayek tidak valid.');
            return redirect()->to('driver/register');
        }
        list($trackTypeId, $trackId) = explode('|', $track);

        model('DriverModel')->register(array(
            'name' => $name,
            'phone' => $phone,
            'password' => $password,
            'trackTypeId' => $trackTypeId,
            'trackId' => $trackId,
            'region' => $region ?: 'bdo',
        ));

        session()->setFlashdata('success', 'Registrasi berhasil! Akun Anda akan aktif setelah diverifikasi admin.');
        return redirect()->to('driver/login');
    }

    public function logout() {
        session()->remove('driverId');
        return redirect()->to('driver/login');
    }

    public function update_location() {
        $this->response->setContentType('application/json');
        $driver = $this->_requireLogin();
        if (!$driver) {
            return $this->response->setJSON(array('status' => 'error', 'message' => 'Not logged in'));
        }

        $lat = floatval($this->request->getPost('lat'));
        $lng = floatval($this->request->getPost('lng'));

        if ($lat == 0 || $lng == 0) {
            return $this->response->setJSON(array('status' => 'error', 'message' => 'Invalid coordinates'));
        }

        // Update driver position
        model('DriverModel')->updateDriverLocation($driver->driverId, $lat, $lng);

        // Check proximity and auto-update trip statuses, then return the live list.
        model('DriverModel')->checkProximityAndUpdate($driver, $lat, $lng);
        return $this->response->setJSON($this->_tripsResponse($driver));
    }

    // Manually update a trip's status (driver-confirmed boarding / drop-off / cancel).
    // Fallback for when GPS proximity isn't accurate enough to auto-update.
    public function update_trip_status() {
        header('Content-Type: application/json');
        $driver = $this->_requireLogin();
        if (!$driver) {
            return $this->response->setJSON(array('status' => 'error', 'message' => 'Not logged in'));
        }

        $tripId = intval($this->request->getPost('tripId'));
        $newStatus = $this->request->getPost('newStatus');

        if (!$tripId || !in_array($newStatus, array('onboard', 'completed', 'cancelled'), true)) {
            return $this->response->setJSON(array('status' => 'error', 'message' => 'Invalid request'));
        }

        $ok = model('DriverModel')->updateTripStatus($tripId, $newStatus, $driver->trackTypeId, $driver->trackId);
        if (!$ok) {
            return $this->response->setJSON(array('status' => 'error', 'message' => 'Trip not found'));
        }

        return $this->response->setJSON($this->_tripsResponse($driver));
    }

    // Builds the standard JSON payload (live trip list + summary) for this driver's track.
    private function _tripsResponse($driver) {
        $trips = model('DriverModel')->getActiveTripsByTrack($driver->trackTypeId, $driver->trackId);
        $tripData = array();
        foreach ($trips as $trip) {
            $tripData[] = array(
                'tripId' => $trip->tripId,
                'passengerName' => $trip->passengerName,
                'passengerCount' => $trip->passengerCount,
                'pickupName' => $trip->pickupName,
                'dropoffName' => $trip->dropoffName,
                'distanceKm' => $trip->distanceKm,
                'price' => model('DriverModel')->formatPrice($trip->price),
                'status' => $trip->status,
                'createdAt' => date('H:i', strtotime($trip->createdAt)),
            );
        }
        $summary = model('DriverModel')->getTripSummaryByTrack($driver->trackTypeId, $driver->trackId);
        return array(
            'status' => 'ok',
            'trips' => $tripData,
            'summary' => array(
                'totalPassengers' => intval($summary->totalPassengers),
                'tripCount' => intval($summary->tripCount),
                'totalRevenue' => model('DriverModel')->formatPrice(intval($summary->totalRevenue)),
            ),
        );
    }

    // Previous version has $jsonResponse parameter. It has now since removed
    // and redirect should be handled by the caller.
    private function _requireLogin() {
        $driverId = session()->get('driverId');
        $driver = $driverId ? model('DriverModel')->getDriverById($driverId) : null;

        // Reject if not logged in, or if approval was revoked mid-session.
        if (!$driver || $driver->status !== 'approved') {
            if ($driver && $driver->status !== 'approved') {
                session()->remove('driverId');
            }
            return false;
        }
        return $driver;
    }
}
