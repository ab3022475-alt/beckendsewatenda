<!doctype html>
<html lang="id">
<body style="font-family:Arial,sans-serif;color:#2b2326">
    <h2>Status pesanan diperbarui</h2>
    <p>Pesanan #{{ $booking->id }} untuk {{ $booking->tent->name }} sekarang berstatus <strong>{{ $statusLabel }}</strong>.</p>
    @if($booking->admin_note)
        <p>Catatan: {{ $booking->admin_note }}</p>
    @endif
    <p>Tanggal sewa: {{ $booking->start_date }} sampai {{ $booking->end_date }}</p>
</body>
</html>
