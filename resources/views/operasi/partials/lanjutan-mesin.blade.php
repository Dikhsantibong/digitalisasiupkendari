{{--
    " — NO. UNIT 13 S.D. 24 DARI 27" behind the unit name of a sheet split over
    several tables (App\Support\PrintColumns). Params: $parts, $part.
--}}
@if (count($parts) > 1)&nbsp;&mdash; NO. UNIT {{ array_key_first($part) + 1 }} S.D. {{ array_key_last($part) + 1 }} DARI {{ array_sum(array_map('count', $parts)) }}@endif
