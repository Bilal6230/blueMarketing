<?php
return ['python'=>env('CORRESPONDENCE_PYTHON'),'chromium'=>env('CORRESPONDENCE_CHROMIUM'),'fine_type_ids'=>env('NOTICE_FINE_TYPE_IDS',''),'block_map'=>json_decode((string)env('NOTICE_BLOCK_MAP','{}'),true)?:[]];
