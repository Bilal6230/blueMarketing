<?php
namespace App\Services\Correspondence;

final class TemplateContent
{
    public const TAGS = ['Notice_No','Current_Date','Customer_Name','Father_Name','CNIC','Phone_No','Address','Plot_No','Block_Name','Plot_Size','Total_Amount','Paid_Amount','Short_Amount','Due_Date','Total_Fine'];
    public static function sanitize(string $html): string
    {
        if(strlen($html)>250000) throw new \InvalidArgumentException('Template too large.');
        $doc=new \DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $out=new \DOMDocument('1.0','UTF-8');
        $root=$out->createElement('div');$out->appendChild($root);
        $allowed=explode(' ','p div span b strong i em u s strike br ul ol li table thead tbody tfoot tr td th h1 h2 h3 h4 h5 h6 sub sup blockquote hr font');
        $drop=explode(' ','script style iframe object embed svg math img link meta form input button textarea select video audio template');
        $styles=explode(' ','font-weight font-style font-size font-family text-decoration text-align color background-color direction vertical-align border border-top border-bottom border-left border-right border-collapse width line-height margin-left margin-right padding-left padding-right');
        $walk=function($node,$parent,$depth=0)use(&$walk,$out,$allowed,$drop,$styles){
            if($depth>80)throw new \InvalidArgumentException('Template nesting too deep.');
            if($node instanceof \DOMText){$parent->appendChild($out->createTextNode($node->nodeValue));return;}
            if(!$node instanceof \DOMElement)return;
            $tag=strtolower($node->tagName);if(in_array($tag,$drop,true))return;
            if(in_array($tag,$allowed,true)){
                $el=$out->createElement($tag);$parent->appendChild($el);$parent=$el;
                foreach(['dir','lang','align','colspan','rowspan','size','face','color'] as $key){
                    $v=$node->getAttribute($key);
                    $pattern=match($key){'dir'=>'/^(rtl|ltr|auto)$/D','lang'=>'/^[a-zA-Z-]{1,20}$/D','align'=>'/^(left|right|center|justify)$/D','colspan','rowspan','size'=>'/^[1-9][0-9]?$/D',default=>'/^[a-zA-Z0-9 ,#().%_-]{1,100}$/D'};
                    if(preg_match($pattern,$v))$el->setAttribute($key,$v);
                }
                $safe=[];
                foreach(explode(';',$node->getAttribute('style')) as $part){
                    $pair=explode(':',$part,2);if(count($pair)!==2)continue;
                    [$k,$v]=array_map('trim',$pair);$k=strtolower($k);
                    if(in_array($k,$styles,true)&&preg_match("~^[a-zA-Z0-9 ,#.%'\x22()+/-]{1,160}$~D",$v)&&!preg_match('/(?:url|expression|var|attr)\s*\(/i',$v))$safe[]=$k.':'.$v;
                }
                if($safe)$el->setAttribute('style',implode(';',$safe));
            }
            foreach($node->childNodes as $child)$walk($child,$parent,$depth+1);
        };
        $body=$doc->getElementsByTagName('body')->item(0);
        if($body)foreach($body->childNodes as $node)$walk($node,$root);
        $result='';foreach($root->childNodes as $node)$result.=$out->saveHTML($node);
        return $result;
    }
    public static function validateTags(string $html): void
    {
        $plain=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
        preg_match_all('/\{([^{}]*)\}/u',$plain,$matches);
        foreach($matches[1] as $tag)if(!in_array($tag,self::TAGS,true)||!str_contains($html,'{'.$tag.'}'))throw new \InvalidArgumentException('Unknown or split variable: '.$tag);
        if(preg_match('/[{}]/',preg_replace('/\{[^{}]*\}/u','',$plain)))throw new \InvalidArgumentException('Incomplete variable.');
    }
    public static function preview(string $html, ?int $sampleIndex=null): string
    {
        $html=self::sanitize($html);self::validateTags($html);
        $values=['NTC-2026-0001','01-12-2026','Sample Customer','Sample Father','00000-0000000-0','03000000000','Sample Address','A-01','A','5 Marla','2,000,000','450,000','150,000','15-12-2026','10,000'];
        if($sampleIndex!==null){if($sampleIndex<1||$sampleIndex>150)throw new \InvalidArgumentException('Invalid sample number.');$values[0]='SAMPLE-'.str_pad((string)$sampleIndex,4,'0',STR_PAD_LEFT);$values[2]='Sample Customer '.$sampleIndex;$values[7]='SAMPLE-PLOT-'.$sampleIndex;}
        return strtr($html,array_combine(array_map(fn($t)=>'{'.$t.'}',self::TAGS),array_map(fn($v)=>htmlspecialchars($v,ENT_QUOTES,'UTF-8'),$values)));
    }
    public static function defaults(): array
    {
        $start='<div dir="rtl" lang="ur" style="text-align:right;font-family:Noto Nastaliq Urdu, Jameel Noori Nastaleeq, serif;font-size:24px;line-height:2"><p>حوالہ نمبر: {Notice_No} | تاریخ: {Current_Date}</p><p>بنام: محترم {Customer_Name} ولد {Father_Name}</p>';
        $en='<div dir="ltr" lang="en"><p>Reference: {Notice_No} | Date: {Current_Date}</p><p>Dear {Customer_Name},</p>';
        $extra=[];
        $templates=[
            'first'=>['First Notice','Payment reminder','Please arrange payment of the verified outstanding amount of Rs. {Short_Amount} for plot {Plot_No} by {Due_Date}.','پلاٹ {Plot_No} کے واجب الادا {Short_Amount} روپے {Due_Date} تک ادا کریں۔'],
            'second'=>['Second Reminder','Second payment reminder','This is a second reminder to settle the verified outstanding amount of Rs. {Short_Amount} for plot {Plot_No} by {Due_Date}. Please contact the office if you have already paid.','یہ دوسرا یاد دہانی کا نوٹس ہے۔ پلاٹ {Plot_No} کے واجب الادا {Short_Amount} روپے {Due_Date} تک جمع کروائیں۔ اگر ادائیگی ہو چکی ہے تو دفتر سے رابطہ کریں۔'],
            'final_en'=>['Final Warning','Final payment warning','Please settle the verified outstanding amount of Rs. {Short_Amount} for plot {Plot_No} by {Due_Date}. Any further action will be subject to the applicable contract and approved policy.','پلاٹ {Plot_No} کے واجب الادا {Short_Amount} روپے {Due_Date} تک ادا کریں۔ مزید کارروائی معاہدے اور منظور شدہ پالیسی کے مطابق ہو گی۔'],
            'possession'=>['Possession Notice','Possession information','Please contact the project office to confirm the possession requirements and eligibility for plot {Plot_No}. This letter does not establish possession eligibility.','پلاٹ {Plot_No} کے قبضے کی شرائط اور اہلیت کی تصدیق کے لیے دفتر سے رابطہ کریں۔ یہ خط قبضے کی اہلیت کی تصدیق نہیں ہے۔'],
            'development'=>['Development Charges Notice','Development charges information','Please contact the project office for a verified development charge statement for plot {Plot_No} before making payment.','پلاٹ {Plot_No} کے ترقیاتی اخراجات کا تصدیق شدہ حساب حاصل کرنے کے لیے ادائیگی سے پہلے دفتر سے رابطہ کریں۔'],
            'cancel'=>['Cancellation Notice','Booking cancellation confirmation','The cancellation of your booking for plot {Plot_No} is recorded. Please contact the project office for the authorized settlement statement.','پلاٹ {Plot_No} کی بکنگ کی منسوخی ریکارڈ ہو چکی ہے۔ منظور شدہ حساب کے لیے دفتر سے رابطہ کریں۔'],
        ];
        foreach($templates as $key=>[$category,$name,$english,$urdu]){
            $extra[$key.'_en']=['name'=>$name.' (English)','category'=>$category,'language'=>'en','body_html'=>$en.'<p><strong>'.$name.'</strong></p><p>'.$english.'</p></div>'];
            if(!in_array($key,['first','final_en'],true))$extra[$key.'_ur']=['name'=>$name.' (Urdu)','category'=>$category,'language'=>'ur','body_html'=>str_replace(' ولد {Father_Name}','',$start).'<p>'.$urdu.'</p></div>'];
        }
        return [
            'overdue'=>['name'=>'Overdue Payment Notice (Urdu)','category'=>'First Notice','body_html'=>$start.'<p>شناختی کارڈ نمبر: {CNIC} | موبائل نمبر: {Phone_No}</p><p>پتہ: {Address}</p><p><strong>موضوع: بقایا جات کی ادائیگی کا نوٹس (پلاٹ {Plot_No}، بلاک {Block_Name})</strong></p><p>محترم جناب/محترمہ،</p><p>سوسائٹی کے ریکارڈ کے مطابق آپ نے پلاٹ نمبر {Plot_No} (سائز {Plot_Size}، بلاک {Block_Name}) بک کروایا ہوا ہے، جس کی کل مالیت {Total_Amount} روپے ہے۔</p><p>اب تک {Paid_Amount} روپے جمع ہو چکے ہیں جبکہ شیڈول کے مطابق {Short_Amount} روپے واجب الادا ہیں۔</p><p>مورخہ {Due_Date} تک بقایا جات سوسائٹی کے مجاز اکاؤنٹ میں جمع کروا کر رسید حاصل کریں۔ اگر رقم جمع کروا چکے ہیں تو رسید کی کاپی آفس میں جمع کروائیں۔</p><p>والسلام،<br>منیجر ریکوری اینڈ سیلز<br>(سوسائٹی کا نام)</p></div>'],
            'final'=>['name'=>'Final Warning Notice (Urdu)','category'=>'Final Notice','body_html'=>$start.'<p>پلاٹ نمبر: {Plot_No} | بلاک: {Block_Name} | سائز: {Plot_Size}</p><p><strong>موضوع: حتمی وارننگ نوٹس برائے ادائیگی بقایا جات بصورت دیگر منسوخی پلاٹ</strong></p><p>محترم جناب/محترمہ،</p><p>اس سے قبل بھی بقایا جات کی ادائیگی کے لیے یاددہانی کے نوٹسز ارسال کیے جا چکے ہیں لیکن واجب الادا رقم {Short_Amount} روپے جمع نہیں کروائی گئی۔</p><p>مورخہ {Due_Date} تک تمام بقایا جات جمع کروائیں۔ مقررہ تاریخ تک ادائیگی نہ ہونے کی صورت میں انتظامیہ اپنے قواعد و ضوابط کے تحت الاٹمنٹ منسوخ کرنے کا حق محفوظ رکھتی ہے۔</p><p>والسلام،<br>انتظامیہ / لیگل ڈیپارٹمنٹ<br>(سوسائٹی کا نام)</p></div>']
        ]+$extra;
    }
}
