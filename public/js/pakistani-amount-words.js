/* Shared Pakistani money wording for every voucher.  Keep the established
 * numberToWords.toWords interface, but use crore/lakh and retain paisa. */
(function(root){
    'use strict';
    const units=['Zero','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    const tens=['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    function chunk(n){
        const words=[];
        if(n>=100){words.push(units[Math.floor(n/100)]+' Hundred'); n%=100;}
        if(n>=20){words.push(tens[Math.floor(n/10)]);n%=10;}
        if(n) words.push(units[n]);
        return words.join(' ');
    }
    function wholeWords(n){
        const parts=[];
        for(const [scale,label] of [[100000000000n,'Kharab'],[1000000000n,'Arab'],[10000000n,'Crore'],[100000n,'Lakh'],[1000n,'Thousand']]){
            if(n>=scale){parts.push(wholeWords(n/scale)+' '+label);n%=scale;}
        }
        if(n) parts.push(chunk(Number(n)));
        return parts.join(' ')||'Zero';
    }
    function toWords(raw){
        const value=typeof raw==='number' ? (Number.isFinite(raw)&&Math.abs(raw)<=Number.MAX_SAFE_INTEGER/100?raw.toFixed(2):'') : String(raw??'').trim().replace(/,/g,'');
        const match=/^(-?)(\d{1,15})(?:\.(\d*))?$/.exec(value);
        if(!match)return '';
        let whole=BigInt(match[2]),fraction=(match[3]||'').padEnd(3,'0');
        let paisa=Number(fraction.slice(0,2))+(Number(fraction[2])>=5?1:0);
        if(paisa===100){whole++;paisa=0;}
        return (match[1]&&(whole||paisa)?'Minus ':'')+wholeWords(whole)+(paisa?' and '+chunk(paisa)+' Paisa':'');
    }
    root.numberToWords={toWords};
})(typeof window!=='undefined'?window:globalThis);
