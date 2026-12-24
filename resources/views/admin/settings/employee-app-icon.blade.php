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
    <h4 class="settings-section-title">Employee App Icon</h4>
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
    $(bindEmployeeAppIcon);
    $(document).on('ajax:panel-updated.employeeAppIcon',bindEmployeeAppIcon);
})(jQuery);
</script>
@endpush
