<?php

namespace App\Models;

use CodeIgniter\Model;

class DriverModel extends Model {

    // --- Driver Auth ---

    public function authenticate($phone, $password) {
        $query = $this->db->table('drivers')->where(array('phone' => $phone))->get();
        $driver = $query->getRow();
        if ($driver && password_verify($password, $driver->password)) {
            return $driver;
        }
        return false;
    }

    public function register($data) {
        $data['password'] = password_hash($data['password'], PASSWORD_BCRYPT);
        // New drivers start unverified; an admin approves them via /dev/drivers.
        $data['status'] = 'pending';
        return $this->db->table('drivers')->insert($data);
    }

    public function getDriverById($driverId) {
        $query = $this->db->table('drivers')->where(array('driverId' => $driverId))->get();
        return $query->getRow();
    }

    public function phoneExists($phone) {
        return $this->db->table('drivers')->where(array('phone' => $phone))->get()->getNumRows() > 0;
    }

    // Normalize an Indonesian phone number to a canonical 62xxxxxxxxxx form so the
    // same number can't be registered twice in different notations (08.., +62.., 62..).
    public function normalizePhone($phone) {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (substr($digits, 0, 2) === '62') {
            // already in country-code form
        } else if (substr($digits, 0, 1) === '0') {
            $digits = '62' . substr($digits, 1);
        } else if ($digits !== '') {
            $digits = '62' . $digits;
        }
        return $digits;
    }

    // Basic sanity check: 62 + (8..) national number, total 10-15 digits.
    public function isValidPhone($normalizedPhone) {
        return preg_match('/^62[0-9]{8,13}$/', $normalizedPhone) === 1;
    }

    // --- Driver Location ---

    public function updateDriverLocation($driverId, $lat, $lng) {
        return $this->db->table('drivers')
            ->where('driverId', $driverId)
            ->update(array('currentLat' => $lat, 'currentLng' => $lng));
    }

    // Check proximity and auto-update trip statuses. Returns updated trips.
    // This is a convenience fallback only; the driver can always set status manually
    // (see updateTripStatus) in case GPS accuracy isn't good enough to trigger it.
    public function checkProximityAndUpdate($driver, $lat, $lng) {
        $pickupRadius = config('Tirtayasa')->driver_pickup_radius_km;
        $dropoffRadius = config('Tirtayasa')->driver_dropoff_radius_km;

        // Get active + onboard trips for this track
        $trips = $this->db->table('trips')
            ->where('trackTypeId', $driver->trackTypeId)
            ->where('trackId', $driver->trackId)
            ->whereIn('status', array('active', 'onboard'))
            ->get()->getResult();

        foreach ($trips as $trip) {
            if ($trip->status === 'active') {
                $distToPickup = $this->calculateDistance($lat, $lng, $trip->pickupLat, $trip->pickupLng);
                if ($distToPickup <= $pickupRadius) {
                    $this->db->table('trips')
                        ->where('tripId', $trip->tripId)
                        ->update(array('status' => 'onboard'));
                    $trip->status = 'onboard';
                }
            } else if ($trip->status === 'onboard') {
                $distToDropoff = $this->calculateDistance($lat, $lng, $trip->dropoffLat, $trip->dropoffLng);
                if ($distToDropoff <= $dropoffRadius) {
                    $this->db->table('trips')
                        ->where('tripId', $trip->tripId)
                        ->update(array('status' => 'completed'));
                    $trip->status = 'completed';
                }
            }
        }

        return $trips;
    }

    // Manually move a trip to a new status. Scoped to the driver's track so a driver
    // can only touch trips on their own trayek. Returns true on success.
    public function updateTripStatus($tripId, $newStatus, $trackTypeId, $trackId) {
        $allowed = array('onboard', 'completed', 'cancelled');
        if (!in_array($newStatus, $allowed, true)) {
            return false;
        }
        $this->db->table('trips')
            ->where('tripId', $tripId)
            ->where('trackTypeId', $trackTypeId)
            ->where('trackId', $trackId)
            ->update(array('status' => $newStatus));
        return $this->db->affectedRows() > 0;
    }

    // --- Admin verification ---

    public function getDriversByStatus($status = null) {
        $builder = $this->db->table('drivers')
            ->select('drivers.driverId, drivers.name, drivers.phone, drivers.region, drivers.status, drivers.createdAt, drivers.verifiedAt, drivers.trackTypeId, drivers.trackId, tracks.trackName, tracktypes.name as trackTypeName')
            ->join('tracks', 'tracks.trackTypeId = drivers.trackTypeId AND tracks.trackId = drivers.trackId', 'left')
            ->join('tracktypes', 'tracktypes.trackTypeId = drivers.trackTypeId', 'left');
        if ($status !== null) {
            $builder->where('drivers.status', $status);
        }
        $builder->orderBy("FIELD(drivers.status,'pending','approved','rejected')", '', false)
            ->orderBy('drivers.createdAt', 'DESC');
        return $builder->get()->getResult();
    }

    public function setDriverStatus($driverId, $status) {
        if (!in_array($status, array('pending', 'approved', 'rejected'), true)) {
            return false;
        }
        $this->db->table('drivers')
            ->where('driverId', $driverId)
        ->update(array(
                'status' => $status,
                'verifiedAt' => $status === 'approved' ? date('Y-m-d H:i:s') : null,
            ));
        return $this->db->affectedRows() >= 0;
    }

    // --- Trips (by track, not by driver) ---

    public function getActiveTripsByTrack($trackTypeId, $trackId) {
        return $this->db->table('trips')
            ->where('trackTypeId', $trackTypeId)
            ->where('trackId', $trackId)
            ->whereIn('status', array('active', 'onboard'))
            ->orderBy('createdAt', 'DESC')
            ->get()->getResult();
    }

    // Returns a combined summary for a track:
    //   - tripCount: live trips currently in progress (active + onboard) -> "Trip Aktif"
    //   - totalPassengers / totalRevenue: accumulated over trips COMPLETED today, so a
    //     driver's earnings keep adding up as trips finish instead of resetting to 0.
    //     Scoped to today (DATE(createdAt) = CURDATE()) so the totals don't grow unbounded.
    public function getTripSummaryByTrack($trackTypeId, $trackId) {
        // Live trips (active + onboard) for the "Trip Aktif" count.
        $live = $this->db->table('trips')
            ->select('COUNT(*) as tripCount')
            ->where('trackTypeId', $trackTypeId)
            ->where('trackId', $trackId)
            ->whereIn('status', array('active', 'onboard'))
            ->get()->getRow();

        // Trips completed today for the accumulated passenger/revenue totals.
        $completed = $this->db->table('trips')
            ->select('COUNT(*) as completedCount, COALESCE(SUM(passengerCount),0) as totalPassengers, COALESCE(SUM(price),0) as totalRevenue')
            ->where('trackTypeId', $trackTypeId)
            ->where('trackId', $trackId)
            ->where('status', 'completed')
            ->where('DATE(createdAt) = CURDATE()', null, false)
            ->get()->getRow();

        return (object) array(
            'tripCount' => intval($live->tripCount),
            'completedCount' => intval($completed->completedCount),
            'totalPassengers' => intval($completed->totalPassengers),
            'totalRevenue' => intval($completed->totalRevenue),
        );
    }

    public function addTrip($data) {
        $data['distanceKm'] = $this->calculateDistance(
            $data['pickupLat'], $data['pickupLng'],
            $data['dropoffLat'], $data['dropoffLng']
        );
        $data['price'] = $this->calculatePrice($data['distanceKm'], $data['passengerCount']);
        $this->db->table('trips')->insert($data);
        return $this->db->insertID();
    }

    // --- Track List ---

    public function getTracks() {
        return $this->db->table('tracks')
            ->select('tracks.trackId, tracks.trackTypeId, tracks.trackName, tracktypes.name as trackTypeName')
            ->join('tracktypes', 'tracktypes.trackTypeId = tracks.trackTypeId')
            ->orderBy('tracktypes.name', 'ASC')
            ->orderBy('tracks.trackName', 'ASC')
            ->get()->getResult();
    }

    public function getTrackName($trackTypeId, $trackId) {
        $row = $this->db->table('tracks')
            ->select('tracks.trackName, tracktypes.name as trackTypeName')
            ->join('tracktypes', 'tracktypes.trackTypeId = tracks.trackTypeId')
            ->where('tracks.trackTypeId', $trackTypeId)
            ->where('tracks.trackId', $trackId)
            ->get()->getRow();
        return $row ? $row->trackTypeName . ' - ' . $row->trackName : '';
    }

    // --- Price Calculation ---

    public function calculateDistance($lat1, $lng1, $lat2, $lng2) {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadius * $c, 2);
    }

    public function calculatePrice($distanceKm, $passengerCount = 1) {
        $baseFare = config('Tirtayasa')->driver_base_fare;
        $perKmRate = config('Tirtayasa')->driver_per_km_rate;
        $pricePerPerson = $baseFare + ceil($distanceKm) * $perKmRate;
        return $pricePerPerson * $passengerCount;
    }

    public function formatPrice($price) {
        return 'Rp ' . number_format($price, 0, ',', '.');
    }
}
