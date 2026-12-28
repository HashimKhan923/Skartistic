<?php

// Points for messages from the website forms. From "limit" on, a message goes to the Spam folder. Nothing is thrown away.
return [
    'limit' => 5,
    'fastest' => 4, // seconds a person needs at least for the form

    // Words that only advertisers use here (4 points for each)
    'strong' => [
        'backlink', 'guest post', 'top of search results', 'top of the search results', 'ahead of competitors', 'search appearance', '1st page', 'wholesale price', 'b2b data', 'company data', 'body posture', 'dog harness', 'escort', 'unique advertising platform',
        'website has potential', 'your site is live', 'pick the keywords', 'drives targeted traffic', 'drive targeted traffic', 'no long seo', 'seo takes months', 'seen first and chosen', 'shows up first', 'showing up first', 'browsing your website', 'connected tv ad', 'exchange your vault', 'previous email didn',
        'opt out', 'opt-out', 'unsubscribe', 'casino', 'viagra', 'crypto invest', 'you didn\'t ask for it', 'most teams i speak to', 'jailbroken', 'firestick', 'web design agencies', 'haven\'t heard back from you', 'proof of payment as requested', 'rechtsanwalt', 'low energy and no motivation', 'desktop tool called', 'freeb2bdata', 'outreach messages', 'cold outreach', 'million us-dollar', 'million companies', 'million people', 'mood support',
    ],
    // Common in advertising, but customers use them too (2 points for each, 4 at most)
    'weak' => [
        'reach out and let you know', 'hope this email finds you', 'reaching out from', 'reaching out here', 'one of your competitors', 'your competitors', 'our system', 'keywords', '% off', 'free shipping', 'shop now', 'buy now', 'within 24 hours', 'limited time', 'marketing manager for', 'targeted traffic', 'rank higher', 'agencies', 'we offer a different approach', 'can help your business', 'your business deserves', 'free trial', 'no strings attached', 'for clients, and', 'media specialist', 'agency partnership', 'organic traffic', 'we provide seo', 'our pricing', 'website for free', 'search traffic', 'targeted visitors',
    ],
    'short_links' => ['tinyurl.com', 'bit.ly', 'cutt.ly', 't.ly', 'is.gd', 'rb.gy', 'shorturl.at', 'goo.su'],
    'link_ends' => ['ru', 'xn--p1ai', 'рф', 'su', 'top', 'xyz', 'click', 'icu', 'cn', 'bid', 'loan', 'win'],
];
