<?php

declare(strict_types=1);

/*
 * The options of a server form (OptionCardGroup) say what is wrong with them: with an error, the fieldset is marked
 * invalid and points to the line under the cards, as the hand-made groups it replaced did (Tipo de cuenta, Qué hará en
 * Humetría, A quién se aplica la Guía III).
 */
it('ties the error under the cards to their group', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/humetria/option-card-group.tsx');

    expect($source)
        ->toContain('const errorId = useId();')
        ->toMatch('/aria-describedby=\{\s*error === undefined \? undefined : errorId\s*\}/')
        ->toMatch('/aria-invalid=\{\s*error === undefined \? undefined : true\s*\}/')
        ->toMatch('/<p\s+id=\{errorId\}\s+role="alert"/');
});
