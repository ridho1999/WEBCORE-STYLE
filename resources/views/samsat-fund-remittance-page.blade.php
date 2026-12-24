<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekonsiliasi Dana Samsat</title>
    @livewireStyles
</head>
<body>
    @livewire('master::livewire.samsat-fund-remittance-dashboard', ['bankCode' => $bankCode, 'role' => $role])

    @livewireScripts
</body>
</html>
