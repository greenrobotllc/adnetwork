{{-- Phone banner creative (~320x50), embedded cross-origin. Expects $ad, $clickUrl, $imageSrc. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $ad->brand_name }}</title></head>
<body style="margin:3px; padding:3px; vertical-align:middle; background-color:white; font-family:sans-serif">
<div style="border:0; vertical-align:middle; width:310px; height:40px">
    <center>
        <table border="0">
            <tr>
                <td style="vertical-align:middle">
                    <a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}">
                        @if ($imageSrc)<img src="{{ $imageSrc }}" width="30" height="30" alt="{{ $ad->brand_name }}">@endif
                    </a>
                </td>
                <td>
                    <a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}">{{ $ad->headline }}</a>
                </td>
            </tr>
        </table>
    </center>
</div>
</body>
</html>
