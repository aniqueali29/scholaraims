<?php
/**
 * GoogleDriveAdapter.php
 * Handles Google Drive OAuth 2.0, Resumable Uploads & Quota Management
 * Uses narrow scope: https://www.googleapis.com/auth/drive.file
 */

require_once(__DIR__ . '/SecurityHelper.php');

class GoogleDriveAdapter {
    public static function isConnected($conn) {
        $stmt = $conn->prepare("SELECT gdrive_refresh_token FROM backup_settings WHERE id = 1");
        if (!$stmt) return false;
        $stmt->execute();
        $res = $stmt->get_result();
        $connected = false;
        if ($res && $row = $res->fetch_assoc()) {
            $connected = !empty($row['gdrive_refresh_token']);
        }
        $stmt->close();
        return $connected;
    }
    /**
     * Get Client Credentials from DB, Env, or Constant
     */
    public static function getCredentials($conn = null) {
        $id = '';
        $secret = '';

        if ($conn) {
            $stmt = $conn->prepare("SELECT gdrive_client_id, gdrive_client_secret FROM backup_settings WHERE id = 1");
            $stmt?->execute();
            $res = $stmt ? $stmt->get_result()->fetch_assoc() : null;
            $stmt?->close();
            if (!empty($res['gdrive_client_id'])) {
                $id = $res['gdrive_client_id'];
                $rawSecret = $res['gdrive_client_secret'] ?? '';
                if (!empty($rawSecret)) {
                    $decoded = base64_decode($rawSecret, true);
                    $isSecV1 = ($decoded !== false && substr($decoded, 0, 6) === 'SEC_V1');

                    if ($isSecV1) {
                        // Encrypted SEC_V1 payload: Decrypt directly and DO NOT auto-migrate if decrypt fails
                        $secret = SecurityHelper::decrypt($rawSecret);
                    } else {
                        // Pre-existing unencrypted legacy plaintext: Migrate once to SEC_V1
                        $decryptedSecret = SecurityHelper::decrypt($rawSecret);
                        if (!empty($decryptedSecret)) {
                            $secret = $decryptedSecret;
                        } else {
                            $secret = $rawSecret;
                            $encryptedSecret = SecurityHelper::encrypt($rawSecret);
                            if (!empty($encryptedSecret)) {
                                $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_client_secret = ? WHERE id = 1");
                                $stmt->bind_param("s", $encryptedSecret);
                                $stmt->execute();
                                $stmt->close();
                            }
                        }
                    }
                }
            }
        }

        if (empty($id)) {
            $id = $_ENV['GOOGLE_CLIENT_ID'] ?? getenv('GOOGLE_CLIENT_ID') ?: '';
            $secret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: '';
        }

        return ['client_id' => trim($id), 'client_secret' => trim($secret)];
    }

    /**
     * Get OAuth Authorization URL (Supports Direct & Central Gateway Routing)
     */
    public static function getAuthUrl($redirectUri, $conn = null) {
        $creds = self::getCredentials($conn);

        // If local client credentials exist, use direct OAuth flow
        if (!empty($creds['client_id']) && !empty($creds['client_secret'])) {
            if (session_status() === PHP_SESSION_NONE) session_start();
            $_SESSION['gdrive_oauth_state'] = bin2hex(random_bytes(16));

            $params = [
                'response_type' => 'code',
                'client_id' => $creds['client_id'],
                'redirect_uri' => $redirectUri,
                'scope' => 'https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/userinfo.email',
                'access_type' => 'offline',
                'prompt' => 'consent',
                'state' => $_SESSION['gdrive_oauth_state']
            ];
            return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
        }

        // Zero-Setup Fallback: Route via Centralized ScholarAIMS OAuth Gateway
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $gatewayUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . '/scholaraims/api/oauth_gateway.php?action=authorize&return_url=' . urlencode($redirectUri);
        return $gatewayUrl;
    }

    /**
     * Exchange Auth Code for Refresh Token & Save Connected Account
     */
    public static function handleCallback($authCode, $redirectUri, $conn, $state = null) {
        if (session_status() === PHP_SESSION_NONE) session_start();

        // Validate session state token if direct OAuth flow
        if (isset($_SESSION['gdrive_oauth_state'])) {
            if (empty($state) || !hash_equals($_SESSION['gdrive_oauth_state'], $state)) {
                unset($_SESSION['gdrive_oauth_state']);
                throw new Exception("Security Alert: OAuth state validation failed. Possible CSRF attack.");
            }
            unset($_SESSION['gdrive_oauth_state']);
        }

        $creds = self::getCredentials($conn);
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'code' => $authCode,
            'client_id' => $creds['client_id'],
            'client_secret' => $creds['client_secret'],
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code'
        ]));

        $res = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($res, true);

        if (empty($data['refresh_token'])) {
            throw new Exception($data['error_description'] ?? 'Failed to retrieve refresh token from Google.');
        }

        $encryptedRefreshToken = SecurityHelper::encrypt($data['refresh_token']);
        $accessToken = $data['access_token'];

        // Get User Email & Storage Quota
        $quota = self::fetchQuotaFromApi($accessToken);
        $email = $quota['email'] ?? 'google.user@drive.com';
        $used = $quota['used'] ?? 0;
        $total = $quota['total'] ?? 0;

        $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_connected = 1, gdrive_email = ?, gdrive_refresh_token = ?, gdrive_quota_used = ?, gdrive_quota_total = ? WHERE id = 1");
        $stmt->bind_param("ssii", $email, $encryptedRefreshToken, $used, $total);
        $stmt->execute();
        $stmt->close();

        return true;
    }

    /**
     * Fetch Fresh Access Token using Encrypted Refresh Token
     */
    public static function getAccessToken($conn) {
        $stmt = $conn->prepare("SELECT gdrive_refresh_token, gdrive_connected FROM backup_settings WHERE id = 1");
        if (!$stmt) return null;
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$res || !$res['gdrive_connected'] || empty($res['gdrive_refresh_token'])) {
            return null;
        }

        $refreshToken = SecurityHelper::decrypt($res['gdrive_refresh_token']);
        if (empty($refreshToken)) return null;

        $creds = self::getCredentials($conn);
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'client_id' => $creds['client_id'],
            'client_secret' => $creds['client_secret'],
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token'
        ]));

        $response = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($response, true);

        return $data['access_token'] ?? null;
    }

    /**
     * Fetch Storage Quota & User Info
     */
    public static function fetchQuotaFromApi($accessToken) {
        $ch = curl_init('https://www.googleapis.com/drive/v3/about?fields=user,storageQuota');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $res = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($res, true);

        return [
            'email' => $data['user']['emailAddress'] ?? 'Google Drive Account',
            'used' => (int)($data['storageQuota']['usage'] ?? 0),
            'total' => (int)($data['storageQuota']['limit'] ?? 16106127360) // 15GB default fallback
        ];
    }

    /**
     * Update DB Storage Quota Stats
     */
    public static function refreshQuota($conn) {
        $token = self::getAccessToken($conn);
        if (!$token) return false;

        $quota = self::fetchQuotaFromApi($token);
        $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_email = ?, gdrive_quota_used = ?, gdrive_quota_total = ? WHERE id = 1");
        $stmt->bind_param("sii", $quota['email'], $quota['used'], $quota['total']);
        $stmt->execute();
        $stmt->close();

        return $quota;
    }

    /**
     * Check if a file still exists on Google Drive (Differentiates HTTP 404/410 from network blips)
     */
    public static function checkFileExists($driveFileId, $conn) {
        $accessToken = self::getAccessToken($conn);
        if (!$accessToken || empty($driveFileId)) return true; // Default to true on network/auth failure to prevent false unmarking

        $ch = curl_init("https://www.googleapis.com/drive/v3/files/" . urlencode($driveFileId) . "?fields=id,trashed");
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        if ($curlErr !== 0) {
            return true; // Network failure, assume file exists
        }

        if ($httpCode === 404 || $httpCode === 410) {
            return false; // Confirmed deleted
        }

        if ($httpCode === 200) {
            $data = json_decode($res, true);
            return empty($data['trashed']);
        }

        return true;
    }

    /**
     * Permanently Delete a File from Google Drive
     */
    public static function deleteFile($driveFileId, $conn) {
        $accessToken = self::getAccessToken($conn);
        if (!$accessToken || empty($driveFileId)) return false;

        $ch = curl_init("https://www.googleapis.com/drive/v3/files/" . urlencode($driveFileId));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 204 || $httpCode === 404 || $httpCode === 410) {
            self::refreshQuota($conn);
            return true;
        }

        return false;
    }

    /**
     * Streamed Resumable Upload (5MB Chunks to prevent memory overflow)
     */
    public static function uploadFileResumable($filePath, $filename, $mimeType, $conn, &$progress = 0) {
        $accessToken = self::getAccessToken($conn);
        if (!$accessToken) {
            throw new Exception('Google Drive is not connected.');
        }

        if (!file_exists($filePath)) {
            throw new Exception('Source backup file does not exist.');
        }

        $fileSize = filesize($filePath);

        // Step 1: Initialize Resumable Upload Session
        $metaData = json_encode([
            'name' => $filename,
            'description' => 'ScholarAIMS Backup Archive'
        ]);

        $ch = curl_init('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $metaData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: ' . $mimeType,
            'X-Upload-Content-Length: ' . $fileSize
        ]);

        $response = curl_exec($ch);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headers = substr($response, 0, $headerSize);
        curl_close($ch);

        // Extract Location URI
        preg_match('/Location: (.*)\r\n/i', $headers, $matches);
        $uploadUrl = trim($matches[1] ?? '');

        if (empty($uploadUrl)) {
            throw new Exception('Failed to obtain Google Drive resumable upload URL.');
        }

        // Step 2: Upload Chunks (5MB each)
        $chunkSize = 5 * 1024 * 1024; // 5MB
        $handle = fopen($filePath, 'rb');
        $bytesUploaded = 0;
        $driveFileId = null;

        while (!feof($handle)) {
            $data = fread($handle, $chunkSize);
            $length = strlen($data);
            $start = $bytesUploaded;
            $end = $bytesUploaded + $length - 1;

            $ch = curl_init($uploadUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Length: ' . $length,
                'Content-Range: bytes ' . $start . '-' . $end . '/' . $fileSize
            ]);

            $chunkRes = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $bytesUploaded += $length;
            $progress = floor(($bytesUploaded / $fileSize) * 100);

            if ($httpCode === 200 || $httpCode === 201) {
                $json = json_decode($chunkRes, true);
                $driveFileId = $json['id'] ?? true;
                break;
            } elseif ($httpCode !== 308) { // 308 Resume Incomplete
                fclose($handle);
                throw new Exception('Error during resumable Google Drive upload: HTTP ' . $httpCode);
            }
        }

        fclose($handle);
        self::refreshQuota($conn);

        return $driveFileId;
    }

    /**
     * Download a file from Google Drive to local destination path
     */
    public static function downloadFile($driveFileId, $destinationPath, $conn) {
        $accessToken = self::getAccessToken($conn);
        if (!$accessToken || empty($driveFileId)) {
            throw new Exception("Google Drive is not connected or authorization token is missing.");
        }

        $url = "https://www.googleapis.com/drive/v3/files/" . urlencode($driveFileId) . "?alt=media";
        $fp = fopen($destinationPath, 'w+');
        if (!$fp) {
            throw new Exception("Failed to open destination path for cloud download.");
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300); // 5 min max for large backup archives
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($httpCode !== 200) {
            @unlink($destinationPath);
            throw new Exception("Google Drive download failed with HTTP status {$httpCode}.");
        }

        return true;
    }

    /**
     * Auto-sync and re-link Google Drive File IDs for backup files mirrored in cloud
     */
    public static function syncCloudFileIds($conn) {
        $accessToken = self::getAccessToken($conn);
        if (!$accessToken) return false;

        $url = "https://www.googleapis.com/drive/v3/files?q=name+contains+'.slbackup'+and+trashed=false&fields=files(id,name)&pageSize=100";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $res) {
            $data = json_decode($res, true);
            $files = $data['files'] ?? [];
            $stmt = $conn->prepare("UPDATE backup_jobs SET drive_file_id = ? WHERE (file_path = ? OR file_path LIKE ?) AND (drive_file_id IS NULL OR drive_file_id = '')");
            foreach ($files as $file) {
                $name = basename($file['name']);
                $id = $file['id'];
                if (!empty($name) && !empty($id) && $stmt) {
                    $likePattern = "%" . addcslashes($name, '%_\\');
                    $stmt->bind_param("sss", $id, $name, $likePattern);
                    $stmt->execute();
                }
            }
            if ($stmt) {
                $stmt->close();
            }
            return true;
        }

        return false;
    }

    /**
     * Disconnect Google Drive
     */
    public static function disconnect($conn) {
        $stmt = $conn->prepare("UPDATE backup_settings SET gdrive_connected = 0, gdrive_email = NULL, gdrive_refresh_token = NULL, gdrive_quota_used = 0, gdrive_quota_total = 0 WHERE id = 1");
        if ($stmt) {
            $stmt->execute();
            $stmt->close();
        }
        return true;
    }
}
?>
