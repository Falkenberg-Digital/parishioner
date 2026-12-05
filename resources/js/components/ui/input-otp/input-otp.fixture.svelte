<script lang="ts">
    // Test fixture: renders every variant of this component for input-otp.test.ts.
    import { InputOTP, InputOTPGroup, InputOTPSeparator, InputOTPSlot } from '.';

    let value = $state('');
</script>

<label for="otp">One-time code</label>
<InputOTP id="otp" bind:value maxlength={6}>
    <InputOTPGroup>
        <InputOTPSlot index={0} />
        <InputOTPSlot index={1} />
        <InputOTPSlot index={2} />
    </InputOTPGroup>
    <InputOTPSeparator />
    <InputOTPGroup>
        <InputOTPSlot index={3} />
        <InputOTPSlot index={4} />
        <InputOTPSlot index={5} />
    </InputOTPGroup>
</InputOTP>
<p>Code: {value}</p>
