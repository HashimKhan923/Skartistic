<?php

// Section headings editable in Admin > Section Headings.
// Each part is [text, colour]; 'accent' is the theme's brand purple, null the normal text colour.
$a = 'accent';

return [
    'Homepage' => [
        'home.services'     => ['Services', 'Our Expertise', [['Services that ', null], ['hit.', $a]]],
        'home.work'         => ['Featured work', 'Selected Work', [["Work we're ", null], ['proud of.', $a]]],
        'home.clients'      => ['Client logos', 'Our Clients', [['Trusted by ', null], ['great teams.', $a]]],
        'home.trust'        => ['Verified & partners', 'Credentials', [['Verified, registered and ', null], ['connected.', $a]]],
        'home.stats'        => ['Statistics', 'By the Numbers', [['The work, ', null], ['in numbers.', $a]]],
        'home.process'      => ['Process', 'How It Works', [['Three steps. ', null], ['Zero fluff.', $a]]],
        'home.testimonials' => ['Testimonials', 'Client Voices', [['They said it. ', null], ['We did it.', $a]]],
        'home.pricing'      => ['Pricing', 'Investment', [['Clear ', null], ['pricing.', $a]]],
        'home.quote'        => ['Quote builder', 'Pricing', [['Your exact price in ', null], ['2 minutes.', $a]]],
        'home.faq'          => ['FAQ', 'Questions', [['Got ', null], ['questions?', $a]]],
        'home.cta'          => ['Call to action', null, [['Build something ', null], ['extraordinary.', '#d9d5fb']]],
        'home.instagram'    => ['Instagram', 'Instagram', [['Follow our ', null], ['latest posts.', $a]]],
    ],
    'About' => [
        'about.team'   => ['Team', 'The Crew', [['Meet the ', null], ['Team.', $a]]],
        'about.values' => ['Core values', null, []],
        'about.awards' => ['Milestones', null, []],
        'about.faq'    => ['FAQ', null, []],
        'about.cta'    => ['Call to action', null, [['Ready to start ', null], ['your project?', '#d9d5fb']]],
    ],
    'Services' => [
        'services.hero'    => ['Page title', null, [['What we ', null], ['do.', $a]]],
        'services.list'    => ['Service list', 'Our Expertise', [['Full-cycle ', null], ['digital.', $a]]],
        'services.process' => ['Process', 'How We Work', [['Our ', null], ['process.', $a]]],
        'services.cta'     => ['Call to action', null, [['Ready to build ', null], ['something great?', '#d9d5fb']]],
    ],
    'Pricing' => [
        'pricing.hero'    => ['Page title', null, [['Straight up ', null], ['pricing.', $a]]],
        'pricing.compare' => ['Compare plans', 'Compare Plans', [['Find the plan that ', null], ['fits.', $a]]],
        'pricing.faq'     => ['FAQ', 'Questions', [['Pricing ', null], ['FAQ.', $a]]],
        'pricing.cta'     => ['Call to action', null, [['Not sure which ', null], ['plan to pick?', '#d9d5fb']]],
    ],
    'Portfolio & Gallery' => [
        'portfolio.hero' => ['Portfolio title', null, [['Our ', null], ['work.', $a]]],
        'portfolio.cta'  => ['Portfolio call to action', null, [['Like what ', null], ['you see?', '#d9d5fb']]],
        'gallery.hero'   => ['Gallery title', null, [['Our ', null], ['gallery.', $a]]],
    ],
    'Team' => [
        'team.hero' => ['Page title', null, [['The ', null], ['crew.', $a]]],
        'team.list' => ['Team list', 'Our People', [['Meet the ', null], ['team.', $a]]],
        'team.join' => ['Join us', 'Join Us', [['Want to be on ', null], ['this team?', $a]]],
    ],
    'Blog' => [
        'blog.hero'    => ['Page title', null, [['Latest ', null], ['insights.', $a]]],
        'blog.related' => ['Related articles', 'Keep Reading', [['More from ', null], ['the blog.', $a]]],
    ],
    'Careers' => [
        'careers.hero' => ['Page title', null, [['Join the ', null], ['team.', $a]]],
        'careers.why'  => ['Why join us', 'Why SK Artistic', [['Work on things ', null], ['that matter.', $a]]],
        'careers.jobs' => ['Openings', 'Open Roles', [['Current ', null], ['openings.', $a]]],
    ],
    'Contact & Audit' => [
        'contact.hero' => ['Contact title', null, [["Let's ", null], ['talk.', $a]]],
        'contact.form' => ['Contact form', 'Get In Touch', [["We'd love to hear ", null], ['from you.', $a]]],
        'contact.next' => ['What happens next', 'What Happens Next', [['From message to ', null], ['kick-off.', $a]]],
        'contact.faq'  => ['Contact FAQ', 'Before You Write', [['Quick ', null], ['answers.', $a]]],
        'audit.hero'   => ['Free audit title', null, [['Free ', null], ['audit.', $a]]],
        'audit.list'   => ["Free audit: what's included", "What's Included", [['Your digital presence, ', null], ['reviewed.', $a]]],
    ],
];
