<?php

namespace App\Services\Assistant;

/**
 * Contextual fast path for clearly expressed decisions about the open form.
 * This is not the conversation parser: longer or unclear requests still go to
 * the configured language model. No method here ever writes business records.
 */
final class SubmissionLanguage
{
    public static function blocksApproval(string $message): bool
    {
        return (bool)preg_match('/[?؟"“”]|\b(?:not|never|don[’\']?t|do not|no|nahi|nahin|nhi|mat|agar|if|unless|cancel|stop|wait|ruk|ruko|change|edit|modify|replace|correct|adjust|badal|badlo|tabdeel|abhi nahi|na\s+(?:kar|kr|karo|karna|karen))\b|نہیں|مت\s|نہ\s|नहीं|मत\s/iu',$message);
    }

    public static function direct(string $message,string $name,bool $reviewed): ?string
    {
        $text=mb_strtolower(trim($message));
        // A question, conditional, quotation or negative is not approval. Let
        // the model explain it without bypassing the final safety guard.
        if(self::blocksApproval($text)) return null;
        $text=preg_replace('/[.!،,۔]+/u',' ',$text)??$text;
        $text=preg_replace('/\s+/u',' ',trim($text))??$text;
        if($name!=='') $text=preg_replace('/(?:^|\s)'.preg_quote(mb_strtolower($name),'/').'(?=\s|$)/u',' ',$text)??$text;
        $text=preg_replace('/\s+/u',' ',trim($text))??$text;
        if(preg_match('/^(?:yes|confirm|submit|save|haan|han|ji|ok|okay|theek hai|thik hai|ہاں|تصدیق|ٹھیک ہے)$/uD',$text)) return 'submit_current';

        // Recognize the action in ordinary word order, pronouns and polite
        // Roman Urdu/English phrasing. Anchoring the whole expression ensures
        // field-edit instructions and descriptions are NOT treated as approval.
        $action='(?:save|submit|confirm|approve|finali[sz]e|final|proceed|commit|mahfooz|mehfooz|jama|go\s+ahead)';
        $word='(?:ab|abhi|is|iss|isko|isey|ise|isay|us|usko|usay|usse|ussey|ye|yeh|yehi|task|form|current|same|this|it|the|one|with|ko|to|kar|kr|karo|karu|karna|karain|karen|karein|kardein|kardain|kardena|krde|krdo|kardo|krden|de|do|den|dain|dein|dena|dijiye|please|pls|kindly|meri|mere|meray|taraf|se|haan|han|ji|bilkul|theek|thik|hai|ok|okay|now|just|and|aap|chalo|chalain|bhai|bai|yaar|done|na)';
        if(preg_match('/^(?=.*\b'.$action.'\b)(?:'.$action.'|'.$word.')(?:\s+(?:'.$action.'|'.$word.'))*$/uD',$text)) return 'submit_current';
        if($reviewed&&preg_match('/^(?:haan|han|yes|okay|ok|theek hai|thik hai|bilkul)(?:\s+(?:ab|isko|usko|kar|kr|do|karo|krdo|kardo|dein|den|please|na))*$/uD',$text)) return 'submit_current';
        return null;
    }
}
