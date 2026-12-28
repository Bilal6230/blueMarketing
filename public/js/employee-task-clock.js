/* Server-anchored, read-only task stopwatch and last-day deadline countdown. */
(function(factory){
 'use strict';
 var clock=factory();
 if(typeof module==='object'&&module.exports)module.exports=clock;
 else if(typeof jQuery!=='undefined')jQuery.blueTaskClock=clock;
})(function(){
 'use strict';
 var DAY=86400000;
 function timestamp(value){
  if(typeof value!=='string'||!value)return null;
  var result=Date.parse(value);
  return Number.isFinite(result)?result:null;
 }
 function seconds(value){
  return Number.isFinite(Number(value))?Math.max(0,Math.floor(Number(value))):0;
 }
 function format(value){
  var n=seconds(value);
  return [Math.floor(n/3600),Math.floor(n%3600/60),n%60].map(v=>String(v).padStart(2,'0')).join(':');
 }
 function snapshot(data,now){
  var start=timestamp(data.start),deadline=timestamp(data.deadline),final=String(data.final)==='1';
  var running=!final&&start!==null;
  var tracked=seconds(data.tracked);
  var elapsed=tracked+(running?Math.max(0,Math.floor(now/1000)-Math.floor(start/1000)):0);
  var left=final||deadline===null?null:deadline-now;
  var completed=timestamp(data.completed);
  // The server supplies a frozen, whole-second result for completed rows.
  // Keep the timestamp calculation for older cached rows and fixtures only.
  var hasFinalResult=typeof data.late==='string',serverLate=hasFinalResult&&/^\d+$/.test(data.late);
  var completedLate=final&&completed!==null&&deadline!==null&&(hasFinalResult?serverLate:completed>=deadline);
  var late=completedLate?(serverLate?seconds(data.late):Math.floor((completed-deadline)/1000)):0;
  return {elapsed:elapsed,running:running,tracked:tracked,overdue:left!==null&&left<=0,
   countdown:(left!==null&&left<=DAY)||completedLate,remaining:left===null?null:Math.max(0,Math.ceil(left/1000)),
   overdueSeconds:left===null?0:Math.max(0,Math.floor(-left/1000)),lateSeconds:late,completedLate:completedLate,
   deadline:left!==null?deadline:null};
 }
 function makeAnchor(monotonic){
  var base=null,at=0;
  return {reset(value){
   var parsed=timestamp(value);
   if(parsed===null)return false;
   base=parsed;at=monotonic();return true;
  },now(){
   return base===null?null:base+Math.max(0,monotonic()-at);
  }};
 }
 function data($row){
  return {start:$row.attr('data-task-clock-start'),deadline:$row.attr('data-task-clock-deadline'),
   tracked:$row.attr('data-task-clock-tracked'),final:$row.attr('data-task-clock-final'),status:$row.attr('data-task-clock-status'),completed:$row.attr('data-task-clock-completed'),
   late:$row.attr('data-task-clock-late'),deadlineLocal:$row.attr('data-task-clock-deadline-local'),completionLocal:$row.attr('data-task-clock-completion-local')};
 }
 function write($elements,value){
  $elements.each(function(){
   var $node=jQuery(this);
   if($node.text()!==value)$node.text(value);
  });
 }
 function update($scope,source,now,modal){
  if(now===null||!source)return;
  var state=snapshot(source,now);
  var $elapsed=$scope.find('[data-task-clock-elapsed]');
  $elapsed.prop('hidden',!modal&&!state.running&&state.tracked===0).toggleClass('is-running',state.running);
  write($elapsed.find('[data-task-clock-elapsed-label]'),state.running?'Running':'Tracked');
  write($elapsed.find('[data-task-clock-elapsed-value]'),format(state.elapsed));
  var $due=$scope.find('[data-task-clock-deadline-display]');
  $due.prop('hidden',!state.countdown).toggleClass('is-overdue',state.overdue||state.completedLate);
  write($due.find('[data-task-clock-deadline-label]'),state.completedLate?'Completed late by':state.overdue?'Overdue by':'Due in');
  write($due.find('[data-task-clock-deadline-value]'),format(state.completedLate?state.lateSeconds:state.overdue?state.overdueSeconds:state.remaining));
  // Exact evidence uses the application timezone, not the browser's.
  var evidence=[source.deadlineLocal?'Overdue from '+source.deadlineLocal:'',source.completionLocal?'Completed at '+source.completionLocal:''].filter(Boolean).join(' · ');
  $scope.find('[data-task-clock-evidence]').prop('hidden',!evidence);
  write($scope.find('[data-task-clock-evidence]'),evidence);
  if(source.status){
   var status=state.completedLate?'Completed late':(state.overdue?'Overdue · ':'')+source.status;
   write($scope.find('[data-task-clock-status-label],[data-detail=status]'),status);
   $scope.find('[data-task-clock-status-label]').toggleClass('bm-task-status-overdue',state.overdue||state.completedLate);
   $scope.children('[data-task-col=status]').attr('data-directory-value',status);
   $scope.find('[data-task-clock-due-date]').toggleClass('text-danger font-weight-bold',state.overdue||state.completedLate);
  }
 }
 return {format:format,snapshot:snapshot,makeAnchor:makeAnchor,data:data,update:update};
});
