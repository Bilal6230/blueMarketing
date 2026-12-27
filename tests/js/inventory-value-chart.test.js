'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.join(__dirname,'../..');
const blade=fs.readFileSync(path.join(root,'resources/views/admin/plots/inventory.blade.php'),'utf8');
assert.ok(blade.includes("@push('script')"));
assert.ok(!blade.includes('cdn.jsdelivr.net/npm/chart.js'));
const values={chartData:{total:3,sold:1,unsold:1,hold:1},sizeChartData:{totalSize:12,soldSize:5,unsoldSize:5,holdSize:2},
    residentialChartData:{sold:1,unsold:1,hold:0},shopsChartData:{sold:0,unsold:0,hold:1},valueChartData:{sold:3100000.25,pending:2500000,hold:500000}};
let script=blade.match(/<script>\s*(function createPieChart[\s\S]*?)<\/script>/)[1]
    .replace(/\{\{ \$(\w+)\['(\w+)'\] \}\}/g,(_,group,key)=>values[group][key])
    .replace('@json($valueChartData)',JSON.stringify(values.valueChartData));
const charts={};
const document={getElementById:id=>id==='inventoryValueChart'&&!showInventory?null:{id}};
let showInventory=true;
function Chart(canvas,config){charts[canvas.id]=config;}
vm.runInNewContext(script,{document,Chart});
assert.deepEqual(Array.from(charts.plotsChart.data.datasets[0].data),[1,1,1]);
assert.deepEqual(Array.from(charts.sizeChart.data.datasets[0].data),[5,5,2]);
const inventory=charts.inventoryValueChart;
assert.deepEqual(Array.from(inventory.data.datasets[0].data),[3100000.25,2500000,500000]);
assert.match(inventory.options.tooltips.callbacks.label({datasetIndex:0,index:0},inventory.data),/^Sold: .*50.8%/);
showInventory=false;delete charts.inventoryValueChart;
vm.runInNewContext(script,{document,Chart});
assert.equal(charts.inventoryValueChart,undefined);
console.log('Plot Inventory chart: exact sold/pending/held values, local Chart.js 2 tooltip, no duplicated total slice, empty chart guard passed.');
