<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mark Attendance | Check-In</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= function_exists('getAssetVersion') ? getAssetVersion() : time() ?>">
    <style nonce="<?= CSP_NONCE ?>">
        body { background: #f4f6f9; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .card { width: 100%; max-width: 400px; border: none; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); overflow: hidden; }
        .success-header { background: #1cc88a; padding: 30px; color: white; text-align: center; }
        .error-header { background: #e74a3b; padding: 30px; color: white; text-align: center; }
        .icon-box { font-size: 3rem; margin-bottom: 15px; }
    </style>
</head>
<body>
