<?php

function canViewMinistryDocuments(mysqli $db, int $ministryId): bool
{
    if ($ministryId <= 0) {
        return false;
    }

    if (canEdit()) {
        return true;
    }

    if (!isMember() || empty($_SESSION['user_id'])) {
        return false;
    }

    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT member.contact_id) AS group_matches
        FROM nbbtm_users u
        LEFT JOIN nbbtm_roles r ON r.nbbtm_role_id = u.nbbtm_role_id
        JOIN contacts member
          ON LOWER(TRIM(member.c_email)) = LOWER(TRIM(u.email))
         AND LOWER(TRIM(CONCAT_WS(' ', member.first_name, member.last_name))) = LOWER(TRIM(u.full_name))
        JOIN member_alliance alliance
          ON alliance.contact_id = member.contact_id
         AND alliance.min_comm_id = ?
         AND alliance.is_active = 1
        WHERE u.user_id = ?
          AND u.is_active = 1
          AND COALESCE(NULLIF(r.nbbtm_role_name, ''), u.role) = 'member'
          AND member.is_member = 1
          AND (
              SELECT COUNT(DISTINCT identity.contact_id)
              FROM contacts identity
              WHERE LOWER(TRIM(identity.c_email)) = LOWER(TRIM(u.email))
                AND LOWER(TRIM(CONCAT_WS(' ', identity.first_name, identity.last_name))) = LOWER(TRIM(u.full_name))
          ) = 1
    ");
    $userId = (int)$_SESSION['user_id'];
    $stmt->bind_param('ii', $ministryId, $userId);
    $stmt->execute();
    $access = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $access !== null && (int)$access['group_matches'] > 0;
}
