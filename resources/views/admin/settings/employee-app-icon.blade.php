<div class="tab-pane {{ $employeeAppIconTabActive ? 'active' : '' }}" id="employee-app-icon" data-settings-direct="1">
    <style>
        #employee-app-icon .employee-icon-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:14px}
        #employee-app-icon .employee-icon-choice{display:flex;flex-direction:column;align-items:center;text-align:center;padding:16px;border:1.5px solid #c3d4e7;border-radius:12px;background:#f9fbff;cursor:pointer;transition:border-color .16s,background .16s,box-shadow .16s}
        #employee-app-icon .employee-icon-choice.is-selected{border-color:#1259f4;background:#eef5ff;box-shadow:0 0 0 1px #1259f4}
        #employee-app-icon .employee-icon-choice:focus-within{outline:2px solid #1259f4;outline-offset:2px}
        #employee-app-icon .employee-icon-choice img{width:120px;height:120px;max-width:100%;object-fit:contain;border-radius:22px;margin:4px 0 13px}
        #employee-app-icon .employee-icon-choice .employee-icon-saved{font-size:11px;min-height:22px;color:#14643b}
        #employee-app-icon .employee-icon-choice input{accent-color:#1259f4}
        #employee-app-icon .employee-icon-status{color:#39536d;background:#eef5fa;border:1px solid #d0e0ef;border-radius:8px;padding:11px 13px;margin-bottom:15px}
        @media(prefers-reduced-motion:reduce){#employee-app-icon .employee-icon-choice{transition:none}}
    </style>
    <h4 class="settings-section-title">App Customization</h4>
    <p class="text-muted">Select a launcher icon for all employees and projects on this installation. Compatible installed apps apply the selected icon after connecting to the server. This does not change your website logo, project branding or favicon.</p>
    <form method="POST" action="{{ route('setting.employee-app-icon.save') }}" id="employee-app-icon-form" data-ajax="off" novalidate data-current="{{ $employeeAppIcon }}">
        @csrf
        <div class="employee-icon-status" aria-live="polite">
            <strong>Current icon:</strong> <span data-icon-current-label>{{ \App\Support\EmployeeAppBranding::ICONS[$employeeAppIcon] }}</span>
        </div>
        <div class="employee-icon-grid" role="group" aria-label="Employee app launcher icon">
            @foreach(\App\Support\EmployeeAppBranding::ICONS as $key => $label)
                <label class="employee-icon-choice {{ $employeeAppIcon === $key ? 'is-selected' : '' }}" data-icon-choice="{{ $key }}">
                    <img src="{{ asset('images/employee-app-icons/'.$key.'.png') }}" width="120" height="120" alt="{{ $label }} launcher icon">
                    <span><input type="radio" name="launcher_icon" value="{{ $key }}" data-label="{{ $label }}" @checked($employeeAppIcon === $key) required @disabled(!$canManageEmployeeAppIcon)> {{ $label }}</span>
                    <span class="employee-icon-saved {{ $employeeAppIcon === $key ? '' : 'invisible' }}" data-icon-saved><i class="fas fa-check-circle mr-1"></i>Currently active</span>
                </label>
            @endforeach
        </div>
        @if($canManageEmployeeAppIcon)
            <div class="settings-s1-savebar">
                <button type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-2"></i>Save Employee App Icon</button>
            </div>
        @endif
    </form>
    <h5 class="settings-section-title mt-4">App logo and shared sounds</h5>
    <p class="text-muted">Upload the logo displayed inside the employee app, and the same audio files for browser and mobile alerts. Launcher icons remain limited to choices installed with the APK. Existing alert sounds remain the fallback until devices sync.</p>
    <div class="employee-icon-grid" style="grid-template-columns:repeat(auto-fit,minmax(245px,1fr))">
        @php($branding = $employeeAppBranding ?? ['logo'=>null,'sounds'=>[]])
        @foreach(\App\Support\EmployeeAppBranding::MEDIA as $slot => $label)
            @php($currentAsset = $slot === 'logo' ? $branding['logo'] : ($branding['sounds'][$slot] ?? null))
            <form class="employee-icon-status mb-0" data-app-media-form data-slot="{{ $slot }}" method="POST"
                enctype="multipart/form-data" action="{{ route('setting.employee-app-media.save',['slot'=>$slot]) }}" data-ajax="off" novalidate>
                @csrf
                <h6 class="font-weight-bold mb-2">{{ $label }}</h6>
                <p class="small mb-2"><span data-app-media-status>{{ $currentAsset ? 'Custom asset active' : 'Using built-in default' }}</span></p>
                @if($slot === 'logo')
                    <img data-app-media-preview data-default-src="{{ asset('images/employee-app-icons/default.png') }}"
                        src="{{ $currentAsset['url'] ?? asset('images/employee-app-icons/default.png') }}"
                        alt="App logo preview" style="height:88px;max-width:100%;object-fit:contain;border-radius:8px;background:white">
                @else
                    <audio controls preload="none" data-app-media-preview {{ $currentAsset ? '' : 'hidden' }}
                        @if($currentAsset) src="{{ $currentAsset['url'] }}" @endif style="width:100%;max-width:290px"></audio>
                    <p data-app-media-default class="small text-muted mb-2" {{ $currentAsset ? 'hidden' : '' }}>Built-in alert sound (device sound settings apply).</p>
                @endif
                <small class="d-block text-muted my-2">{{ $slot === 'logo' ? 'PNG, max 2 MB / 2048 × 2048' : 'MP3 or OGG, max 1 MB / 15 seconds' }}</small>
                @if($canManageEmployeeAppIcon)
                    <label class="sr-only" for="employee-media-{{ $slot }}">Upload {{ $label }}</label>
                    <input id="employee-media-{{ $slot }}" name="media" type="file" class="form-control form-control-sm mb-2"
                           accept="{{ $slot === 'logo' ? '.png,image/png' : '.mp3,.ogg,audio/mpeg,audio/ogg' }}">
                    <div class="d-flex flex-wrap" style="gap:6px">
                        <button class="btn btn-sm btn-primary" type="submit" disabled><i class="fas fa-upload mr-1"></i> Save Upload</button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-app-media-reset @disabled(!$currentAsset)>Reset to Default</button>
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</div>
@push('script')
<script>
(function($){
    function bindEmployeeAppIcon(){
        const $form=$('#employee-app-icon-form');
        if(!$form.length||$form.data('iconBound'))return;
        $form.data('iconBound',true);
        let saved=String($form.attr('data-current')),busy=false;
        const $radios=$form.find('[name=launcher_icon]'),$save=$form.find('button[type=submit]');
        function selected(){return String($radios.filter(':checked').val()||'');}
        function refresh(){
            $form.find('[data-icon-choice]').each(function(){
                const $choice=$(this),key=String($choice.attr('data-icon-choice'));
                $choice.toggleClass('is-selected',key===selected());
                $choice.find('[data-icon-saved]').toggleClass('invisible',key!==saved);
            });
            const label=$radios.filter(function(){return this.value===saved;}).attr('data-label');
            $form.find('[data-icon-current-label]').text(label||saved);
            $save.prop('disabled',busy||selected()===saved||!selected());
        }
        $radios.on('change',refresh);
        $form.on('submit',function(event){
            event.preventDefault();event.stopImmediatePropagation();
            if(busy||!$save.length||selected()===saved)return;
            if(!$.blueUiFeedback.validate($form))return;
            busy=true;refresh();
            const values=$form.serialize();
            $radios.prop('disabled',true);
            function release(){busy=false;$radios.prop('disabled',false);refresh();}
            $.blueUiFeedback.confirm({title:'Change Employee App Icon?',text:'This selection applies to all employees on this installation.',confirmText:'Save Icon'}).then(function(ok){
                if(!ok){release();return;}
                $.blueUiFeedback.processing('Saving employee app icon…');
                $.ajax({url:$form.attr('action'),method:'POST',data:values,dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(response){
                        if(!response.success||!$radios.filter(function(){return this.value===response.launcher_icon;}).length){
                            $.blueUiFeedback.outcome('error','Save was not confirmed. Refresh and try again.');return;
                        }
                        saved=String(response.launcher_icon);
                        $form.attr('data-current',saved);
                        $.blueUiFeedback.outcome('success',response.message||'Employee app icon saved.');
                    })
                    .fail(function(xhr){
                        const data=xhr.responseJSON||{},errors=data.errors||{};
                        $.blueUiFeedback.outcome('error',(errors.launcher_icon||[])[0]||data.message||'Unable to save the app icon.');
                    })
                    .always(release);
            },release);
        });
        refresh();
    }
    function bindMediaForms(){
        $('[data-app-media-form]').each(function(){
            const $form=$(this);if($form.data('mediaBound'))return;
            $form.data('mediaBound',true);
            const slot=$form.attr('data-slot'),$input=$form.find('input[type=file]'),$save=$form.find('button[type=submit]'),
                $reset=$form.find('[data-app-media-reset]'),$preview=$form.find('[data-app-media-preview]'),$status=$form.find('[data-app-media-status]');
            if(!$input.length)return;
            let saved=$status.text()==='Custom asset active'?($preview.attr('src')||null):null,
                selected=null,objectUrl=null,busy=false;
            function restore(){
                if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}
                if(selected){objectUrl=URL.createObjectURL(selected);}
                const src=objectUrl||saved||$preview.attr('data-default-src');
                if(slot!=='logo'&&$preview[0]){try{$preview[0].pause();}catch(_){}}
                if(src)$preview.attr('src',src);else $preview.removeAttr('src');
                if(slot!=='logo'){$preview.prop('hidden',!src);$form.find('[data-app-media-default]').prop('hidden',!!src);}
                $status.text(selected?'Previewing upload (not saved)':saved?'Custom asset active':'Using built-in default');
                $save.prop('disabled',busy||!selected);$reset.prop('disabled',busy||(!saved&&!selected));$input.prop('disabled',busy);
            }
            $input.on('change',function(){
                selected=this.files&&this.files[0]||null;
                if(selected){
                    const extension=slot==='logo'?/\.png$/i:/\.(mp3|ogg)$/i,limit=(slot==='logo'?2:1)*1024*1024;
                    if(!extension.test(selected.name)||selected.size===0||selected.size>limit){
                        const message=slot==='logo'?'Choose a PNG image up to 2 MB.':'Choose an MP3 or OGG tone up to 1 MB.';
                        $input.val('');selected=null;
                        $.blueValidationFeedback.showErrors($form,{media:[message]});
                        $.blueUiFeedback.outcome('error',message);
                    }
                }
                restore();
            });
            function submit(operation){
                if(busy||(operation==='upload'&&!selected))return;
                if(operation==='reset'&&!saved){selected=null;$input.val('');restore();return;}
                busy=true;restore();
                $.blueUiFeedback.confirm({
                    title:operation==='reset'?'Reset to Default?':'Publish Custom Asset?',
                    text:'This setting applies to all employees and projects on this installation.',
                    confirmText:operation==='reset'?'Reset':'Save Upload'
                }).then(function(ok){
                    if(!ok){busy=false;restore();return;}
                    const data=new FormData();data.append('_token',$form.find('[name=_token]').val());
                    data.append('operation',operation);if(operation==='upload')data.append('media',selected);
                    $.blueUiFeedback.processing('Saving app customization…');
                    $.ajax({url:$form.attr('action'),method:'POST',data:data,processData:false,contentType:false,dataType:'json',
                        headers:{Accept:'application/json'}})
                    .done(function(response){
                        if(!response.success||response.slot!==slot||
                            (operation==='upload'&&!(response.asset&&response.asset.url))){
                            $.blueUiFeedback.outcome('error','Save was not confirmed.');return;
                        }
                        saved=response.asset&&response.asset.url||null;selected=null;$input.val('');
                        if($.blueAppMedia)$.blueAppMedia.refresh();
                        $.blueUiFeedback.outcome('success',response.message);
                    }).fail(function(xhr){
                        const data=xhr.responseJSON||{},errors=data.errors||{};
                        $.blueValidationFeedback.showErrors($form,errors);
                        $.blueUiFeedback.outcome('error',(errors.media||[])[0]||data.message||'Unable to save the asset.');
                    }).always(function(){busy=false;restore();});
                },function(){busy=false;restore();});
            }
            $form.on('submit',function(event){event.preventDefault();event.stopImmediatePropagation();submit('upload');});
            $reset.on('click',function(){submit('reset');});
            restore();
        });
    }
    $(bindMediaForms);
    $(document).on('ajax:panel-updated.employeeAppMedia',bindMediaForms);
    $(bindEmployeeAppIcon);
    $(document).on('ajax:panel-updated.employeeAppIcon',bindEmployeeAppIcon);
})(jQuery);
</script>
@endpush
