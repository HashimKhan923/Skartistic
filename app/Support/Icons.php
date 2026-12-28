<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** One line-icon set for the site and the dashboard. */
class Icons
{
    private const PATHS = [
        'send' => '<path d="M21 3L10 14M21 3l-7 18-4-7-7-4z"/>',
        'sparkle' => '<path d="M11 4l1.800 5.200L18 11l-5.200 1.800L11 18l-1.800-5.200L4 11l5.200-1.800z"/><path d="M19 3v4M17 5h4M19 17v3M17.500 18.500h3"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
        'file-text' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
        'layers' => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 12.5l9 5 9-5M3 17l9 5 9-5"/>',
        'landmark' => '<path d="M3 21h18M4 10h16L12 4zM6 10v7M10 10v7M14 10v7M18 10v7M4 17h16"/>',
        'pen' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>',
        'user-plus' => '<circle cx="10" cy="8" r="4"/><path d="M2.5 21a7.5 7.5 0 0 1 15 0M19 8v6M16 11h6"/>',
        'star' => '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.300l-5.600 2.900 1.100-6.200L3 9.600l6.200-.9z"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.500 9.300a2.600 2.600 0 0 1 5 .9c0 1.700-2.500 2.300-2.500 3.800M12 17.200v.1"/>',
        'tag' => '<path d="M3 11V4a1 1 0 0 1 1-1h7l10 10-8 8z"/><circle cx="7.500" cy="7.500" r="1.200"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12.500h18"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.500 7l8.500 6 8.500-6"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.500 0 2-1 2-2 0-1.500-1-1.800-1-3s1-2 2.200-2H18a3 3 0 0 0 3-3c0-4.500-4-8-9-8z"/><path d="M7.500 12v.1M9.500 7.700v.1M14.500 7.500v.1"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.500" cy="9.500" r="1.500"/><path d="M4 18l5-5 4 4 3-3 5 5"/>',
        'images' => '<rect x="7" y="3" width="14" height="13" rx="2"/><path d="M17 20H5a2 2 0 0 1-2-2V8M8 14l3.500-3.500 2.500 2.500 2-2 5 4"/>',
        'building' => '<path d="M5 21V4a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v17M15 9h3a1 1 0 0 1 1 1v11M3 21h18M8.500 7h3M8.500 11h3M8.500 15h3"/>',
        'chart' => '<path d="M4 4v15a1 1 0 0 0 1 1h15"/><path d="M8 15l3.500-4 3 2.500L20 7"/>',
        'bars' => '<path d="M4 20V11M10 20V4M16 20v-7M22 20H2"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20.500 20.500L16 16"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.500 8.500l-2 5-5 2 2-5z"/>',
        'receipt' => '<path d="M5 3v18l2.500-1.500L10 21l2-1.500L14 21l2.500-1.500L19 21V3l-2.500 1.500L14 3l-2 1.500L10 3 7.500 4.500z"/><path d="M9 9h6M9 13h6"/>',
        'calculator' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.500 7h7M8.500 11.500v.1M12 11.500v.1M15.500 11.500v.1M8.500 16v.1M12 16v.1M15.500 16v.1"/>',
        'graduation-cap' => '<path d="M12 4l10 5-10 5L2 9z"/><path d="M6 11.500V16c1.500 1.500 3.700 2.300 6 2.300s4.500-.8 6-2.300v-4.500M22 9v6"/>',
        'folder' => '<path d="M3 6a2 2 0 0 1 2-2h4l2.500 3H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'check-square' => '<rect x="3.500" y="3.500" width="17" height="17" rx="3"/><path d="M8 12.200l2.800 2.800L16 9.500"/>',
        'megaphone' => '<path d="M4 10v4a1 1 0 0 0 1 1h2l9 5V4L7 9H5a1 1 0 0 0-1 1zM19 9.500a4 4 0 0 1 0 5M8 15l1 5h2"/>',
        'type' => '<path d="M4 7V5h16v2M12 5v14M9 19h6"/>',
        'cpu' => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="10" y="10" width="4" height="4"/><path d="M9.500 2.500V6M14.500 2.500V6M9.500 18v3.500M14.500 18v3.500M2.500 9.500H6M2.500 14.500H6M18 9.500h3.500M18 14.500h3.500"/>',
        'badge-check' => '<path d="M12 2.500l2.600 1.900 3.200 0 1 3.100 2.600 1.900-1 3.100 1 3.100-2.600 1.900-1 3.100-3.200 0L12 22.500l-2.600-1.900-3.200 0-1-3.100-2.600-1.900 1-3.100-1-3.100 2.600-1.900 1-3.100 3.200 0z" transform="translate(0 -.500)"/><path d="M8.700 12.200l2.300 2.300 4.300-4.500"/>',
        'network' => '<rect x="9" y="3" width="6" height="5" rx="1.200"/><rect x="2.500" y="16" width="6" height="5" rx="1.200"/><rect x="15.500" y="16" width="6" height="5" rx="1.200"/><path d="M12 8v4M5.500 16v-4h13v4"/>',
        'award' => '<circle cx="12" cy="9" r="6"/><path d="M8.500 14L7 22l5-3 5 3-1.500-8"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.500-3.300 7.800-8 9-4.700-1.200-8-4.500-8-9V6z"/><path d="M8.800 12l2.300 2.300 4.200-4.400"/>',
        'lock' => '<rect x="4.500" y="10.500" width="15" height="10" rx="2"/><path d="M8 10.500V7a4 4 0 0 1 8 0v3.500M12 14.500v2"/>',
        'handshake' => '<path d="M11 17l2 2a1.500 1.500 0 0 0 2.200-2M13.500 15.500l2.500 2.500a1.500 1.500 0 0 0 2.200-2.200l-3.700-3.700a2.500 2.500 0 0 0-3.500 0l-.800.8A1.800 1.800 0 0 1 7.700 10l2.600-2.600a4.500 4.500 0 0 1 5.200-.8l.7.3A3 3 0 0 0 18 7h3M21 4v11h-2M3 4v11h2.500l5.300 5a1.500 1.500 0 0 0 2.200-2M3 5h7"/>',
        'lightbulb' => '<path d="M9 18h6M10 21h4M8.500 15.500a6.500 6.500 0 1 1 7 0c-.500.4-.500 1-.500 2.500H9c0-1.500 0-2.100-.500-2.500z"/>',
        'rocket' => '<path d="M5 15c-1.500 1.200-2 5-2 5s3.800-.5 5-2c.7-.8.700-2.100-.100-2.900A2.100 2.100 0 0 0 5 15z"/><path d="M12 15l-3-3a22 22 0 0 1 2-4A12.500 12.500 0 0 1 22 2c0 2.700-.8 7.500-6 11a22 22 0 0 1-4 2zM9 12H4s.500-3 2-4c1.600-1.100 5 0 5 0M12 15v5s3-.5 4-2c1.100-1.600 0-5 0-5"/>',
        'zap' => '<path d="M13 2.500L4 14h7l-1 7.500L19 10h-7z"/>',
        'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.200"/>',
        'heart' => '<path d="M12 20.500S3 15 3 8.800A4.800 4.800 0 0 1 12 6.500a4.800 4.800 0 0 1 9 2.300C21 15 12 20.500 12 20.500z"/>',
        'gem' => '<path d="M6 3h12l4 6-10 12L2 9zM2 9h20M12 21L8 9l3-6M12 21l4-12-3-6"/>',
        'eye' => '<path d="M2 12s3.600-7 10-7 10 7 10 7-3.600 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.300l3.500 2"/>',
        'calendar' => '<rect x="3" y="4.500" width="18" height="16.500" rx="2"/><path d="M3 9.500h18M8 2.500v4M16 2.500v4"/>',
        'pin' => '<path d="M12 21.500s7-6.300 7-11.700a7 7 0 0 0-14 0c0 5.400 7 11.700 7 11.700z"/><circle cx="12" cy="9.800" r="2.500"/>',
        'phone' => '<path d="M21 16.500v3a2 2 0 0 1-2.200 2A19 19 0 0 1 2.600 5.200 2 2 0 0 1 4.500 3h3a2 2 0 0 1 2 1.700c.1 1 .4 1.900.7 2.800a2 2 0 0 1-.5 2.100L8.500 10.800a15 15 0 0 0 5.700 5.700l1.200-1.200a2 2 0 0 1 2.100-.5c.9.3 1.800.6 2.800.7a2 2 0 0 1 .7 1z"/>',
        'message' => '<path d="M21 12a8 8 0 0 1-8 8H4l1.700-3.300A8 8 0 1 1 21 12z"/><path d="M9 10.500h7M9 14h4"/>',
        'bell' => '<path d="M6 9a6 6 0 1 1 12 0c0 6 2.500 7.500 2.500 7.500h-17S6 15 6 9zM10 20.500a2.300 2.300 0 0 0 4 0"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'check' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'archive' => '<rect x="3" y="4" width="18" height="4.500" rx="1.200"/><path d="M5 8.500V18a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8.500M10 12.500h4"/>',
        'arrow-up-right' => '<path d="M7 17L17 7M8 7h9v9"/>',
        'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
        'chevron-left' => '<path d="M15 6l-6 6 6 6"/>',
        'chevron-right' => '<path d="M9 6l6 6-6 6"/>',
        'copy' => '<rect x="8.500" y="8.500" width="12" height="12" rx="2"/><path d="M15.500 8.500V5.500a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h3"/>',
        'trash' => '<path d="M4 6.500h16M9 6.500V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2.500M6 6.500l1 13a1.500 1.500 0 0 0 1.500 1.500h7a1.500 1.500 0 0 0 1.500-1.500l1-13M10 11v6M14 11v6"/>',
        'download' => '<path d="M12 3v12M7 10.500l5 5 5-5M4 20.500h16"/>',
        'upload' => '<path d="M12 16V4M7 8.500l5-5 5 5M4 20.500h16"/>',
        'filter' => '<path d="M4 5h16l-6.500 7.500V19l-3 1.500v-8z"/>',
        'refresh' => '<path d="M20 5v5h-5M4 19v-5h5"/><path d="M19.500 10A8 8 0 0 0 5.300 7.500M4.500 14a8 8 0 0 0 14.200 2.500"/>',
        'server' => '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.500v.1M7 16.500v.1M11 7.500h6M11 16.500h6"/>',
        'database' => '<ellipse cx="12" cy="5.500" rx="8" ry="3"/><path d="M4 5.500v13c0 1.700 3.600 3 8 3s8-1.300 8-3v-13M4 12c0 1.700 3.600 3 8 3s8-1.300 8-3"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'wallet' => '<path d="M3 7a2 2 0 0 1 2-2h12v3M3 7v11a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2H4.500"/><path d="M16.500 14v.1"/>',
        'logout' => '<path d="M9 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4M15 8l4 4-4 4M19 12H9"/>',
        'sidebar' => '<rect x="3" y="4" width="18" height="16" rx="2.500"/><path d="M9.500 4v16"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'sliders' => '<path d="M6 3v7M6 14v7M12 3v3M12 10v11M18 3v11M18 18v3"/><circle cx="6" cy="12" r="2"/><circle cx="12" cy="8" r="2"/><circle cx="18" cy="16" r="2"/>',
        'columns' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16M3 9h18"/>',
        'alert' => '<path d="M12 3.500L2.500 20h19z"/><path d="M12 10v4.500M12 17.300v.1"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.500M12 7.700v.1"/>',
        'link' => '<path d="M10 14a4.500 4.500 0 0 0 6.400 0l3-3A4.500 4.500 0 0 0 13 4.600l-1 1M14 10a4.500 4.500 0 0 0-6.400 0l-3 3A4.500 4.500 0 0 0 11 19.400l1-1"/>',
        'code' => '<path d="M8 7l-5 5 5 5M16 7l5 5-5 5M13.500 4.500l-3 15"/>',
        'smartphone' => '<rect x="6.500" y="2.500" width="11" height="19" rx="2.500"/><path d="M10.500 18.500h3"/>',
        'trending' => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'sparkles' => '<path d="M12 4l1.800 5.200L19 11l-5.200 1.800L12 18l-1.800-5.200L5 11l5.200-1.800zM19 3v4M17 5h4M5 17v3M3.500 18.500h3"/>',
        'book' => '<path d="M5 4h13a1 1 0 0 1 1 1v15H7a2 2 0 0 1-2-2zM5 18a2 2 0 0 1 2-2h12"/>',
        'home' => '<path d="M4 11l8-7 8 7v9a1 1 0 0 1-1 1h-4.500v-6h-5v6H5a1 1 0 0 1-1-1z"/>',
        'dollar' => '<path d="M12 2.500v19M16.500 7c-.7-1.400-2.300-2-4.500-2-2.500 0-4.500 1-4.500 3.200 0 4.800 9.500 2.500 9.500 7.300 0 2.300-2.200 3.500-5 3.500-2.500 0-4.300-.9-5-2.500"/>',
        'video' => '<rect x="2.500" y="5" width="13" height="14" rx="2"/><path d="M15.500 10.500l6-3.500v10l-6-3.500"/>',
        'music' => '<circle cx="6.500" cy="17.500" r="3"/><circle cx="17.500" cy="15.500" r="3"/><path d="M9.500 17.500V5.500l11-2v12"/>',
        'cart' => '<path d="M6 7h12l1.500 13.500h-15z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/>',
        'cloud' => '<path d="M7 18.500h10a4.500 4.500 0 0 0 .9-8.900 6 6 0 0 0-11.600-1A5 5 0 0 0 7 18.500z"/>',
        'save' => '<path d="M5 3.500h11l4 4V19a1.500 1.500 0 0 1-1.500 1.500h-13A1.500 1.500 0 0 1 4 19V4.500a1 1 0 0 1 1-1zM8 3.500V8h7V3.500M7.500 20.500V14h9v6.500"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.300 6.700v.1"/>',
        'flag' => '<path d="M5 21V4M5 4.500c5-3 8 3 14 0v9c-6 3-9-3-14 0"/>',
        'bug' => '<path d="M8 7.500a4 4 0 0 1 8 0"/><rect x="7" y="7.500" width="10" height="12.500" rx="5"/><path d="M12 11v9M7 12H3M21 12h-4M7.500 16.500L4 19M16.500 16.500L20 19M7.500 9L4.500 6.500M16.500 9l3-2.500"/>',
        'package' => '<path d="M12 2.500l8.500 4.800v9.400L12 21.500l-8.500-4.800V7.300z"/><path d="M3.500 7.300L12 12l8.500-4.700M12 12v9.500M7.700 4.900l8.500 4.800"/>',
    ];

    // Emojis saved in the database before icons existed
    private const EMOJI = [
        '🚀' => 'rocket', '🎨' => 'palette', '🤝' => 'handshake', '💡' => 'lightbulb', '🔒' => 'lock', '⚡' => 'zap', '🎯' => 'target', '❤' => 'heart', '💜' => 'heart',
        '💎' => 'gem', '🏆' => 'award', '🏅' => 'award', '🥇' => 'award', '🎖' => 'award', '⭐' => 'star', '🌟' => 'star', '✨' => 'sparkles', '🛡' => 'shield', '🌍' => 'globe', '🌐' => 'globe', '🌎' => 'globe', '👥' => 'users', '📈' => 'trending', '📊' => 'bars',
        '🔍' => 'search', '⏰' => 'clock', '⏱' => 'clock', '📱' => 'smartphone', '💻' => 'code', '🖥' => 'code', '🧩' => 'layers', '🛠' => 'settings', '🔧' => 'settings', '⚙' => 'settings', '📣' => 'megaphone', '📢' => 'megaphone', '🛒' => 'cart',
        '☁' => 'cloud', '🎬' => 'video', '🎥' => 'video', '📝' => 'pen', '✏' => 'pen', '✍' => 'pen', '📦' => 'package', '💬' => 'message', '📬' => 'mail', '✉' => 'mail', '📧' => 'mail', '📞' => 'phone', '📍' => 'pin', '💰' => 'dollar', '💼' => 'briefcase', '🎓' => 'graduation-cap',
        '✅' => 'check', '✓' => 'check', '🔗' => 'link', '🗄' => 'database', '💾' => 'database', '🤖' => 'cpu', '🧠' => 'cpu', '🎵' => 'music', '🏗' => 'building', '🏢' => 'building', '🖼' => 'image', '📄' => 'file-text', '📋' => 'file-text', '🧪' => 'check-square', '🔄' => 'refresh', '♻' => 'refresh', '👁' => 'eye', '🌱' => 'trending', '🔥' => 'zap', '🧭' => 'compass', '🗺' => 'compass', '📐' => 'pen', '🖌' => 'palette', '❓' => 'help', '🏠' => 'home', '📅' => 'calendar', '🗓' => 'calendar',
    ];

    /** Accepts an icon name or a stored emoji. */
    public static function name(?string $value, string $default = 'sparkles'): string
    {
        $value = trim(str_replace("\u{FE0F}", '', (string) $value));

        return isset(self::PATHS[$value]) ? $value : (self::EMOJI[$value] ?? $default);
    }

    /** Best icon for a phrase such as a service feature title. */
    public static function guess(string $text, string $default = 'check'): string
    {
        $rules = [
            'smartphone' => 'mobile|app\b|apps|android|ios|responsive|device', 'search' => 'seo|search|research|discover|audit', 'shield' => 'secur|protect|trust|quality|reliab',
            'zap' => 'fast|speed|performance|quick', 'cart' => 'commerce|shop|store|checkout', 'dollar' => 'payment|price|cost|budget|roi', 'cloud' => 'cloud|host|deploy|devops', 'database' => 'database|data\b',
            'message' => 'chat|support|communicat|feedback', 'trending' => 'market|growth|grow|scal|convert|conversion|result|launch', 'bars' => 'analytic|report|insight|metric', 'cpu' => '\bai\b|automat|machine|integrat|api',
            'palette' => 'brand|colou?r|graphic|visual|logo|creative|identity', 'pen' => 'design|ui|ux|prototype|wireframe|content|copy', 'code' => 'develop|code|web|frontend|backend|build|custom', 'check-square' => 'test|qa',
            'users' => 'user|team|client|people|audience', 'video' => 'video|motion|animat', 'compass' => 'strateg|plan|roadmap|consult', 'refresh' => 'maint|updat|revision', 'settings' => 'manage|cms|setup',
        ];
        foreach ($rules as $icon => $pattern) {
            if (preg_match("~$pattern~i", $text)) return $icon;
        }

        return $default;
    }

    public static function names(): array
    {
        return array_keys(self::PATHS);
    }

    public static function svg(string $name, int|string $size = 20, float $stroke = 1.8, string $class = ''): HtmlString
    {
        return new HtmlString('<svg class="ic '.e($class).'" width="'.e($size).'" height="'.e($size).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.(self::PATHS[self::name($name)]).'</svg>');
    }
}
