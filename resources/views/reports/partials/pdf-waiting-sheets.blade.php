@for ($sheet = 0; $sheet < 8; $sheet++)
    <div class="sheet">
        <div class="kop"><i></i><i></i></div>
        <i style="width: 50%; margin-left: auto; margin-right: auto"></i><i></i><i style="width: 90%"></i>
        <div class="table">{!! str_repeat('<i></i>', 28) !!}</div>
    </div>
@endfor
