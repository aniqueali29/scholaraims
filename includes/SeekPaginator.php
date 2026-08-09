<?php
/**
 * SeekPaginator.php
 * Portable Seek / Cursor Pagination helper for ScholarAIMS
 * Replaces heavy OFFSET pagination with indexed seek operations (0ms on millions of rows).
 */
class SeekPaginator {
    /**
     * Fetch paginated records using seek cursor (id > last_seen_id)
     */
    public static function fetch($conn, $table, $idColumn = 'id', $lastSeenId = 0, $limit = 50, $where = '1=1', $types = '', $params = []) {
        $limit = max(1, min(500, intval($limit)));
        $lastSeenId = intval($lastSeenId);

        $sql = "SELECT * FROM `{$table}` WHERE {$where} AND `{$idColumn}` > ? ORDER BY `{$idColumn}` ASC LIMIT ?";
        
        $bindTypes = $types . "ii";
        $bindParams = array_merge($params, [$lastSeenId, $limit]);

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("[SEEK_PAGINATOR_ERROR] Prepare failed for table {$table}: " . $conn->error);
            return [];
        }

        $stmt->bind_param($bindTypes, ...$bindParams);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) $rows[] = $r;
        }
        $stmt->close();

        return $rows;
    }
}
