<?php
function imageWithFallback($src, $alt = '', $class = '', $style = '') {
    // Base64 error image
    $ERROR_IMG_SRC = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODgiIGhlaWdodD0iODgiIHhtbG5z
    PSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyIgc3Ryb2tlPSIjMDAwIiBzdHJva2UtbGluZWpvaW49InJvdW5k
    IiBvcGFjaXR5PSIuMyIgZmlsbD0ibm9uZSIgc3Ryb2tlLXdpZHRoPSIzLjciPjxyZWN0IHg9IjE2IiB5PSIxNiI
    gd2lkdGg9IjU2IiBoZWlnaHQ9IjU2IiByeD0iNiIvPjxwYXRoIGQ9Im0xNiA1OCAxNi0xOCAzMiAzMiIvPjxjaXJ
    jbGUgY3g9IjUzIiBjeT0iMzUiIHI9IjciLz48L3N2Zz4KCg==';

    // Output the image with onError fallback
    echo '<img src="' . htmlspecialchars($src) . '" alt="' . htmlspecialchars($alt) . '" '
        . 'class="' . htmlspecialchars($class) . '" '
        . 'style="' . htmlspecialchars($style) . '" '
        . 'onerror="this.onerror=null;this.src=\'' . $ERROR_IMG_SRC . '\'; this.dataset.originalUrl=\'' . htmlspecialchars($src) . '\';" />';
}

// Example usage
imageWithFallback('path-to-your-image.jpg', 'My image', 'my-class', 'width:200px;height:200px;');
?>
