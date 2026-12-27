-- Positions des menus de MSFS (avion garé vers 0.0004,0.014) enregistrées avant que FlightTracker ne les ignore.
-- Même zone que FlightTracker::NULL_ZONE : moins de 0,1° de 0,0 en latitude et en longitude.

-- Points de trace
DELETE FROM {track_points} WHERE ABS(latitude) < 0.1 AND ABS(longitude) < 0.1;

-- Arrivée dans la zone : le pilote est revenu aux menus sans atterrir, le vol est interrompu
UPDATE {flights} SET status = 'aborted', arr_latitude = NULL, arr_longitude = NULL
 WHERE ABS(arr_latitude) < 0.1 AND ABS(arr_longitude) < 0.1;

-- Départ dans la zone : premier point réel de la trace
UPDATE {flights} f
  JOIN (SELECT flight_id, MIN(id) AS first_id FROM {track_points} WHERE flight_id IS NOT NULL GROUP BY flight_id) t ON t.flight_id = f.id
  JOIN {track_points} p ON p.id = t.first_id
   SET f.dep_latitude = p.latitude, f.dep_longitude = p.longitude
 WHERE ABS(f.dep_latitude) < 0.1 AND ABS(f.dep_longitude) < 0.1;

-- Départ toujours dans la zone : aucun point réel, ce n'était pas un vol
DELETE FROM {flights} WHERE status <> 'in_progress' AND ABS(dep_latitude) < 0.1 AND ABS(dep_longitude) < 0.1;
