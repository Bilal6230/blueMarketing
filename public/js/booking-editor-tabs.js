/* One booking form across tabs; hidden panels retain values. */
$(function(){
    const $tabs=$('.bm-booking-tabs'),$form=$tabs.closest('form');
    if(!$form.length)return;
    function reveal(field){
        const $pane=$(field).closest('.tab-pane');
        if($pane.length)$tabs.find('a').filter(function(){return $(this).attr('href')==='#'+$pane.attr('id');}).tab('show');
    }
    function revealInvalid(){
        const $invalid=$form.find(':invalid').first();
        if($invalid.length)reveal($invalid);
    }
    // The modal bridge moves the submit button outside the form.
    $(document).on('click','button[type=submit],input[type=submit]',function(){
        if(this.form===$form[0])revealInvalid();
    });
    $form.on('keydown','input',function(e){if(e.key==='Enter')revealInvalid();});
    $form.on('bm:booking-validation',function(e,errors){
        const name=Object.keys(errors||{})[0];
        if(!name)return;
        const parts=name.split('.');
        const bracket=parts.shift()+parts.map(x=>'['+x+']').join('');
        const $field=$form.find('[name]').filter(function(){return this.name===name||this.name===bracket;}).first();
        if($field.length)reveal($field);
    });
    if(location.hash==='#pricing')$tabs.find('#bm-tab-price').tab('show');
    if(location.hash==='#payment-schedule')$tabs.find('#bm-tab-schedule').tab('show');
    $tabs.on('shown.bs.tab','a',function(){
        if(window.parent!==window)window.parent.postMessage({type:'bm-booking-editor-size'},location.origin);
    });
});
