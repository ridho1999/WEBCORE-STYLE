<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Setoran Samsat</title>
    @livewireStyles
</head>
<body>
    @livewire('master::livewire.samsat-slip-deposit-dashboard', ['bankCode' => $bankCode, 'role' => $role])

    @livewireScripts
</body>
</html>
