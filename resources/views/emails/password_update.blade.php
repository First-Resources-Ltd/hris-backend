
<body>
    <table style="max-width:650px; margin:0 auto; border-collapse:collapse; border-bottom: 1px solid #e4e4e4;">
        <tr>
            <td style="margin: 0 auto; border: 1px solid #e4e4e4;">
                <div style="padding: 25px; color:#252525; font-size:12px;">
                    <p>Halo <b>{{ $data['nama_lengkap'] }} - {{ $data['nik'] }}</b></p>
                    <p style="margin:.5em 0;">Kami ingin menginformasikan bahwa Anda menerima email ini karena anda telah melakukan update password pada tanggal : {{ $datetime }} </p>
                    <p style="margin:.5em 0;"><b>Silahkan hubungi HR Team Jika anda tidak melakukan update password.</b></p>
                    <p style="margin:.5em 0;">Berikut kami informasikan data pengguna HR Apps:</p>
                    <hr />
                    <table border="0" cellspacing="1" style="padding-left: 10px">
                        <tr>
                            <td>NIK</td>
                            <td>:</td>
                            <td> {{ $data['nik'] }}</td>
                        </tr>
                        <tr>
                            <td>Nama</td>
                            <td>:</td>
                            <td> {{ $data['nama_lengkap'] }}</td>
                        </tr>
                        <tr>
                            <td>Username</td>
                            <td>:</td>
                            <td> {{ $data['username'] }}</td>
                        </tr>
                        <tr>
                            <td>Kata Kunci </td>
                            <td>:</td>
                            <td> {{ $data['password'] }}</td>
                        </tr>
                    </table>
                    <hr />
                    <p style="margin:.5em 0;">Silahkan gunakan data tersebut untuk kerperluan HR Apps</p>
                </div>
            </td>
        </tr>
        <tr>
            <td style="padding: 13px 0;background-color: #f8f8f8;border:1px solid #e4e4e4;border-bottom-width:0;">
                <table style="width: 100%;vertical-align: top; margin: 10px 0;border-collapse:collapse;">
                    <tr>
                        <td style="font-size:12px;padding: 0; margin: 0; text-align:center;">
                            <div style="font-size:10px;">
                                <div></div>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
