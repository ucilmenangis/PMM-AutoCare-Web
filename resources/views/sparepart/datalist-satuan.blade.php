{{-- Saran satuan untuk <datalist>. Input tetap teks bebas karena satuan sparepart bisa beragam. --}}
<datalist id="saran-satuan">
    @foreach (($saranSatuan ?? collect()) as $saran)
        <option value="{{ $saran }}"></option>
    @endforeach
</datalist>
