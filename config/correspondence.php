<?php
// Keep the workspace opt-in outside local/testing until release acceptance.
return ['enabled'=>env('CORRESPONDENCE_ENABLED', in_array(env('APP_ENV','production'), ['local','testing'], true)),'python'=>env('CORRESPONDENCE_PYTHON'),'chromium'=>env('CORRESPONDENCE_CHROMIUM'),'fine_type_ids'=>env('NOTICE_FINE_TYPE_IDS',''),'project_fine_types'=>json_decode((string)env('NOTICE_PROJECT_FINE_TYPES','{}'),true)?:[],'block_map'=>json_decode((string)env('NOTICE_BLOCK_MAP','{}'),true)?:[]];
