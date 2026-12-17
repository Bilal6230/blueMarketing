<?php
// Available in every environment; deployments may explicitly disable the workspace.
return ['enabled'=>env('CORRESPONDENCE_ENABLED', true),'python'=>env('CORRESPONDENCE_PYTHON'),'chromium'=>env('CORRESPONDENCE_CHROMIUM'),'fine_type_ids'=>env('NOTICE_FINE_TYPE_IDS',''),'project_fine_types'=>json_decode((string)env('NOTICE_PROJECT_FINE_TYPES','{}'),true)?:[],'block_map'=>json_decode((string)env('NOTICE_BLOCK_MAP','{}'),true)?:[]];
