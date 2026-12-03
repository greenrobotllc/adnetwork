{{-- Tablet creative (728x90), embedded cross-origin. Expects $ad, $clickUrl, $imageSrc. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $ad->brand_name }}</title></head>
<body style="margin:0; background-color:white; font-family:sans-serif">
<div style="width:728px; height:90px; background-color:white">
    <center>
        <table>
            <tr>
                <td>
                    <a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}">
                        @if ($imageSrc)<img src="{{ $imageSrc }}" width="70" height="70" alt="{{ $ad->brand_name }}">@endif
                    </a>
                </td>
                <td>
                    <a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}"><center>{{ $ad->headline }}</center></a>
                </td>
            </tr>
        </table>
    </center>
</div>
</body>
</html>
