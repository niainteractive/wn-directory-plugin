<?php namespace NiaInteractive\Directory\Tests;

use NiaInteractive\Directory\Models\Category;
use NiaInteractive\Directory\Models\Entry;
use NiaInteractive\Directory\Models\Relation;
use System\Tests\Bootstrap\PluginTestCase;
use Winter\Storm\Database\ModelException;
use Winter\Storm\Exception\ValidationException;

/**
 * Regression tests for the rules that are easy to break and hard to notice by hand:
 * replacement-cycle rejection, slug reservation, and the category parent guard.
 *
 * Run from the Winter root:
 *   ./vendor/bin/phpunit plugins/niainteractive/directory
 */
class DirectoryModelTest extends PluginTestCase
{
    /* ---------------------------------------------------------------- helpers */

    protected function makeEntry(string $name, array $attributes = []): Entry
    {
        return Entry::create(array_merge([
            'name'    => $name,
            'status'  => 'active',
            'listing' => 'listed',
        ], $attributes));
    }

    protected function makeCategory(string $name, array $attributes = []): Category
    {
        return Category::create(array_merge(['name' => $name], $attributes));
    }

    protected function replace(Entry $source, Entry $target): Relation
    {
        return Relation::create([
            'source_entry_id' => $source->id,
            'target_entry_id' => $target->id,
        ]);
    }

    /* ------------------------------------------------------------- relations */

    public function testChainOfReplacementsIsAllowed()
    {
        $proton = $this->makeEntry('Proton Mail');
        $gmail  = $this->makeEntry('Gmail');
        $tuta   = $this->makeEntry('Tuta');

        $this->replace($proton, $gmail);
        $this->replace($tuta, $proton);

        $this->assertSame(2, Relation::count());
    }

    public function testDirectCycleIsRejected()
    {
        $proton = $this->makeEntry('Proton Mail');
        $gmail  = $this->makeEntry('Gmail');

        $this->replace($proton, $gmail);

        $this->expectException(ValidationException::class);
        $this->replace($gmail, $proton);
    }

    public function testIndirectCycleIsRejected()
    {
        $a = $this->makeEntry('Alpha');
        $b = $this->makeEntry('Bravo');
        $c = $this->makeEntry('Charlie');

        $this->replace($a, $b);
        $this->replace($b, $c);

        $this->expectException(ValidationException::class);
        $this->replace($c, $a);
    }

    public function testSelfRelationIsRejected()
    {
        $entry = $this->makeEntry('Gmail');

        $this->expectException(ValidationException::class);
        $this->replace($entry, $entry);
    }

    public function testUpdatingAnUnrelatedFieldDoesNotTripTheCycleCheck()
    {
        $proton = $this->makeEntry('Proton Mail');
        $gmail  = $this->makeEntry('Gmail');

        $relation = $this->replace($proton, $gmail);
        $relation->note = 'verified 2026-01';
        $relation->save();

        $this->assertSame('verified 2026-01', $relation->fresh()->note);
    }

    /* ------------------------------------------------------------------ slugs */

    public function testEntrySlugIsGeneratedFromTheName()
    {
        $entry = $this->makeEntry('Proton Mail');

        $this->assertSame('proton-mail', $entry->slug);
        $this->assertSame('Proton Mail', $entry->sort_name);
    }

    public function testDuplicateSlugIsRejected()
    {
        $this->makeEntry('Gmail');

        $this->expectException(ValidationException::class);
        $this->makeEntry('Gmail');
    }

    public function testSlugOfASoftDeletedEntryStaysReserved()
    {
        $entry = $this->makeEntry('Gmail');
        $entry->delete();

        $this->assertTrue($entry->trashed());

        try {
            $this->makeEntry('Gmail');
            $this->fail('Recycling a soft-deleted slug should have been rejected.');
        }
        catch (ValidationException $ex) {
            $this->assertStringContainsString('deleted entry', $ex->getMessage());
        }
    }

    public function testRestoredEntryKeepsItsSlugWhenRenamed()
    {
        $entry = $this->makeEntry('Gmail');
        $entry->delete();
        $entry->restore();

        $entry->name = 'Gmail (restored)';
        $entry->save();

        $this->assertSame('gmail', $entry->fresh()->slug);
    }

    /* -------------------------------------------------------------- categories */

    public function testCategorySlugIsGenerated()
    {
        $category = $this->makeCategory('Email and Office');

        $this->assertSame('email-and-office', $category->slug);
    }

    public function testDuplicateCategorySlugIsRejected()
    {
        $this->makeCategory('Email and Office');

        $this->expectException(ValidationException::class);
        $this->makeCategory('Email and Office');
    }

    public function testCategoryWithBlankNameIsRejected()
    {
        $this->expectException(ModelException::class);
        Category::create(['name' => '']);
    }

    public function testCategoryCannotBeItsOwnParent()
    {
        $category = $this->makeCategory('Web and Hosting');

        $this->expectException(ValidationException::class);
        $category->parent_id = $category->id;
        $category->save();
    }

    public function testCategoryCannotMoveUnderItsOwnDescendant()
    {
        $root  = $this->makeCategory('Root');
        $child = $this->makeCategory('Child', ['parent_id' => $root->id]);
        $grand = $this->makeCategory('Grandchild', ['parent_id' => $child->id]);

        $this->expectException(ValidationException::class);
        $root->parent_id = $grand->id;
        $root->save();
    }

    public function testCategoryCannotPointAtAMissingParent()
    {
        $category = $this->makeCategory('Orphan');

        $this->expectException(ModelException::class);
        $category->parent_id = 999999;
        $category->save();
    }

    public function testDescendantIdsReturnsTheWholeSubtree()
    {
        $root  = $this->makeCategory('Root');
        $child = $this->makeCategory('Child', ['parent_id' => $root->id]);
        $grand = $this->makeCategory('Grandchild', ['parent_id' => $child->id]);
        $this->makeCategory('Unrelated');

        $descendants = array_map('intval', $root->descendantIds());
        sort($descendants);

        $expected = [(int) $child->id, (int) $grand->id];
        sort($expected);

        $this->assertSame($expected, $descendants);
    }
}
