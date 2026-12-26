<?php
return ['stations'=>json_decode(env('DL_STATIONS','{}'),true,16,JSON_THROW_ON_ERROR)];