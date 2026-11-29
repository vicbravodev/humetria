<?php

declare(strict_types=1);

// The company's logo in the public frame (surveys and the complaints channel) is 40 px tall: at 32 px a real logo read
// too small on a phone (2ba672877). design-system.md, «Marca», says the same.
it('shows the company logo 40 px tall in the public frame', function (): void {
    $frame = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/public-frame.tsx');

    expect($frame)->toContain('<CompanyMark name={company} className="h-10" />');
});
