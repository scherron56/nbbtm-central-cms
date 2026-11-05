DELIMITER $$

DROP PROCEDURE IF EXISTS get_event_registrations$$

CREATE PROCEDURE get_event_registrations(IN p_prg_evnt_id INT)
BEGIN
    SELECT
        per.registration_id,
        per.prg_evnt_id,
        pe.prg_evnt_name,
        per.contact_id,
        per.payment_status,
        per.is_completed,
        per.registered_at,
        COALESCE(t.titleabr, '') AS titleabr,
        COALESCE(t.titledesc, '') AS titledesc,
        c.first_name,
        c.last_name,
        COALESCE(c.n_sufix, '') AS n_sufix
    FROM prg_evnt_registrations AS per
    JOIN contacts AS c
        ON per.contact_id = c.contact_id
    LEFT JOIN title AS t
        ON c.title_id = t.title_id
        AND t.title_id IN (35, 36, 37, 40, 41)
    JOIN programs_events AS pe
        ON per.prg_evnt_id = pe.prg_evnt_id
    WHERE per.prg_evnt_id = p_prg_evnt_id
    ORDER BY c.last_name, c.first_name;
END$$

DELIMITER ;