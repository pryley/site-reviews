<?php

use GeminiLabs\SiteReviews\Integrations\GamiPress\Commands\SearchUsers;

use function GeminiLabs\SiteReviews\Tests\createUser;

uses()->group('plugin');

/**
 * @return string[]
 */
function gamipressUserNames(SearchUsers $command): array
{
    $command->handle();
    return wp_list_pluck($command->response()['results'], 'display_name');
}

test('gamipress\'s user search matches the name, the nicename and the whole id', function () {
    $userId = createUser(['display_name' => 'Zelda Fitzgerald', 'user_nicename' => 'zfitz']);
    createUser(['display_name' => 'Scott Fitzgerald', 'user_nicename' => 'scott']);

    expect(gamipressUserNames(new SearchUsers('fitzgerald')))->toBe(['Scott Fitzgerald', 'Zelda Fitzgerald'])
        ->and(gamipressUserNames(new SearchUsers('zfitz')))->toBe(['Zelda Fitzgerald'])
        ->and(gamipressUserNames(new SearchUsers((string) $userId)))->toBe(['Zelda Fitzgerald'])
        ->and(gamipressUserNames(new SearchUsers('nobody by this name')))->toBe([]);
});

test('gamipress\'s user search returns 20 users a page and says if more follow', function () {
    foreach (range(1, 21) as $number) {
        createUser(['display_name' => sprintf('Paged Person %02d', $number)]);
    }
    $pageOne = new SearchUsers('Paged Person', 1);
    $pageTwo = new SearchUsers('Paged Person', 2);

    expect(gamipressUserNames($pageOne))->toHaveCount(20)
        ->and($pageOne->response()['more_results'])->toBeTrue()
        ->and(gamipressUserNames($pageTwo))->toBe(['Paged Person 21'])
        ->and($pageTwo->response()['more_results'])->toBeFalse();
});
