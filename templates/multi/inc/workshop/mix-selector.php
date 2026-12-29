<?php if(!defined('access'))exit; ?>
<div class="workshop-machine-selector">
    <span class="workshop-eyebrow">CHAOS MACHINE / GENESIS</span>
    <label class="workshop-field" for="workshop-mix-recipe"><span>Select a mix</span>
        <select id="workshop-mix-recipe" name="recipe" form="workshop-recipe-navigation" data-workshop-mix-selector>
            <option value="">Choose your combination</option>
            <?php foreach($recipeCards as $mixRecipe): ?>
                <option value="<?php echo (int)$mixRecipe['id']; ?>"<?php echo $selected!==null&&(int)$selected['id']===(int)$mixRecipe['id']?' selected':''; ?>><?php echo $esc($mixRecipe['name']??'Workshop mix'); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="workshop-button workshop-button-secondary workshop-load-mix" type="submit" form="workshop-recipe-navigation">Load mix <span aria-hidden="true">&rarr;</span></button>
    <p class="workshop-muted">Choose a combination to load its materials and possible result. Loading a mix does not consume items.</p>
</div>