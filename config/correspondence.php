<?php
// Correspondence availability is permission-based, not environment-based.
return ['enabled'=>true,'python'=>env('CORRESPONDENCE_PYTHON'),'chromium'=>env('CORRESPONDENCE_CHROMIUM'),'fine_type_ids'=>env('NOTICE_FINE_TYPE_IDS',''),'project_fine_types'=>json_decode((string)env('NOTICE_PROJECT_FINE_TYPES','{}'),true)?:[],'block_map'=>json_decode((string)env('NOTICE_BLOCK_MAP','{}'),true)?:[]];
