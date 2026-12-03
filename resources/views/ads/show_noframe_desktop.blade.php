{{-- Desktop leaderboard creative (728x90), embedded cross-origin. Expects $ad, $clickUrl, $imageSrc. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $ad->brand_name }}</title></head>
<body style="margin:0; background-color:white; font-family:sans-serif">
<center>
    <div style="width:718px; height:80px; background-color:white">
        <table>
            <tr>
                <td>
                    <a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}">
                        @if ($imageSrc)<img src="{{ $imageSrc }}" width="80" height="80" alt="{{ $ad->brand_name }}">@endif
                    </a>
                </td>
                <td>
                    <center><a target="_blank" rel="noopener noreferrer sponsored" href="{{ $clickUrl }}">{{ $ad->headline }}</a></center>
                </td>
            </tr>
        </table>
    </div>
</center>
</body>
</html>
