'use strict';
const assert=require('node:assert/strict');
const clock=require('../../public/js/employee-task-clock');
let now=Date.parse('2026-12-23T20:34:30.000000Z');
const deadline='2026-12-24T19:00:00.000000Z';
const base={start:'2026-12-23T20:34:30.000000Z',tracked:30,deadline,final:'0'};

assert.equal(clock.format(80730),'22:25:30');
assert.equal(clock.format(360001),'100:00:01');
assert.equal(clock.format(-10),'00:00:00');
assert.deepEqual(clock.snapshot(base,now),{
 elapsed:30,running:true,tracked:30,overdue:false,countdown:true,remaining:80730,overdueSeconds:0,lateSeconds:0,completedLate:false,deadline:Date.parse(deadline)
});
assert.equal(clock.snapshot(base,now+25_000).elapsed,55);
assert.equal(clock.snapshot(base,now+25_000).remaining,80705);
assert.equal(clock.snapshot({...base,start:''},now+100_000).elapsed,30);
assert.equal(clock.snapshot({...base,start:'2026-12-24T04:00:00Z'},now).elapsed,30);
assert.equal(clock.snapshot(base,Date.parse(deadline)-86_400_001).countdown,false);
assert.equal(clock.snapshot(base,Date.parse(deadline)-86_400_000).countdown,true);
assert.equal(clock.snapshot(base,Date.parse(deadline)-1).remaining,1);
assert.equal(clock.snapshot(base,Date.parse(deadline)).overdue,true);
assert.equal(clock.snapshot(base,Date.parse(deadline)+1000).remaining,0);
assert.equal(clock.snapshot(base,Date.parse(deadline)+35_000).overdueSeconds,35);
const late={...base,final:'1',completed:'2026-12-24T19:01:15Z'};
assert.equal(clock.snapshot(late,Date.parse(deadline)+100_000).lateSeconds,75);
assert.equal(clock.snapshot(late,Date.parse(deadline)+100_000).countdown,true);
assert.equal(clock.snapshot(late,Date.parse(deadline)+999_000).lateSeconds,75);
assert.equal(clock.snapshot({...late,late:'75'},now).lateSeconds,75);
assert.equal(clock.snapshot({...late,late:''},now).completedLate,false);
const longLate={...late,late:'59604',completed:'2026-12-25T11:33:24Z'};
assert.equal(clock.format(clock.snapshot(longLate,Date.parse(deadline)+999_000).lateSeconds),'16:33:24');
assert.equal(clock.snapshot({...base,final:'1'},now).countdown,false);
assert.equal(clock.snapshot({...base,final:'1'},now+5000).running,false);
assert.equal(clock.snapshot({...base,final:'1'},Date.parse(deadline)+1000).overdue,false);
assert.equal(clock.snapshot({...base,deadline:''},now).remaining,null);
assert.equal(clock.snapshot({...base,deadline:'invalid'},now).countdown,false);

// The device wall clock is not trusted; skipped callbacks catch up from
// monotonic elapsed time instead of incrementing one second per callback.
let monotonic=1000;
const anchor=clock.makeAnchor(()=>monotonic);
assert.equal(anchor.now(),null);
assert.equal(anchor.reset('invalid'),false);
assert.equal(anchor.reset('2026-12-23T20:34:30.000000Z'),true);
monotonic+=20_500;
assert.equal(anchor.now(),now+20_500);
assert.equal(clock.snapshot(base,anchor.now()).elapsed,50);
assert.equal(clock.snapshot(base,anchor.now()).remaining,80710);
assert.equal(anchor.reset('2026-12-23T20:35:00Z'),true);
assert.equal(anchor.now(),now+30_000);
console.log('Employee task clock: stopwatch, pause, final hour/day, midnight and monotonic refresh passed.');
