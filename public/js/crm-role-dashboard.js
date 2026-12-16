(function($){
'use strict';
$(function(){
 var $root=$('#crm-role-dashboard');if(!$root.length)return;
 var $select=$('#crm-role-profile'),$metrics=$('#crm-role-metrics'),$status=$('#crm-role-status'),$refresh=$('#crm-role-refresh');
 var labels={sales:'Sales',creative:'Creative',media_buyer:'Media Buyer',operations:'Operations',management:'Management'},data={},busy=false,loaded=false;
 function render(){
  $metrics.empty();
  var widgets=data[$select.val()]||{};
  Object.keys(widgets).forEach(function(key){
   $('<div class="crm-dashboard-metric">').append($('<span>').text(key),$('<strong>').text(widgets[key])).appendTo($metrics);
  });
  $status.text(Object.keys(widgets).length?'':'No authorized widgets for this dashboard.');
 }
 function load(){
  if(busy)return;busy=true;$refresh.prop('disabled',true);$status.text('Loading authorized metrics…');
  $.ajax({url:$root.attr('data-url'),dataType:'json',cache:false,headers:{Accept:'application/json'}}).done(function(result){
   var selected=$select.val();data=result||{};$select.empty();
   Object.keys(labels).forEach(function(key){if(Object.prototype.hasOwnProperty.call(data,key))$select.append($('<option>').val(key).text(labels[key]));});
   if(Object.prototype.hasOwnProperty.call(data,selected))$select.val(selected);
   $select.prop('disabled',!$select.children().length);loaded=true;render();
  }).fail(function(){$metrics.empty();$select.empty().prop('disabled',true);data={};loaded=false;$status.text('Dashboard unavailable or access denied.');}).always(function(){busy=false;$refresh.prop('disabled',false);});
 }
 $('a[href="#crm-role-pane"]').on('shown.bs.tab',function(){if(!loaded)load();});
 $refresh.on('click',load);$select.on('change',render);
 if($('#crm-role-pane').hasClass('active'))load();
});
})(jQuery);
